<?php

use App\Enums\StockMovementType;
use App\Inventory\Exceptions\ImmutableStockMovement;
use App\Inventory\Exceptions\InsufficientStock;
use App\Inventory\Exceptions\InvalidStockMovement;
use App\Inventory\StockLedger;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->user = User::factory()->for($this->tenant)->operator()->create();
    $this->product = Product::factory()->for($this->tenant)->create(['name' => 'Fita adesiva']);
    $this->matriz = Warehouse::factory()->for($this->tenant)->create(['code' => 'MATRIZ']);
    $this->filial = Warehouse::factory()->for($this->tenant)->create(['code' => 'FILIAL']);
    $this->ledger = app(StockLedger::class);

    $this->actingAs($this->user);
});

/**
 * Sum of the ledger for a product in a warehouse, straight from the database.
 */
function ledgerSum(Product $product, Warehouse $warehouse): int
{
    return (int) StockMovement::query()
        ->where('product_id', $product->id)
        ->where('warehouse_id', $warehouse->id)
        ->sum('quantity');
}

it('records a receipt and creates the balance on first use', function () {
    $movement = $this->ledger->receive($this->product, $this->matriz, 40, 'NF 1234', $this->user);

    expect($movement->type)->toBe(StockMovementType::Receipt)
        ->and($movement->quantity)->toBe(40)
        ->and($movement->balance_after)->toBe(40)
        ->and($movement->reason)->toBe('NF 1234')
        ->and($movement->user_id)->toBe($this->user->id)
        ->and($movement->tenant_id)->toBe($this->tenant->id)
        ->and($this->ledger->balance($this->product, $this->matriz))->toBe(40)
        ->and(StockLevel::query()->count())->toBe(1);
});

it('issues stock as a negative movement', function () {
    $this->ledger->receive($this->product, $this->matriz, 10);

    $movement = $this->ledger->issue($this->product, $this->matriz, 4, 'Consumo interno');

    expect($movement->type)->toBe(StockMovementType::Issue)
        ->and($movement->quantity)->toBe(-4)
        ->and($movement->balance_after)->toBe(6)
        ->and($this->ledger->balance($this->product, $this->matriz))->toBe(6);
});

it('refuses an issue that would leave the balance negative and changes nothing', function () {
    $this->ledger->receive($this->product, $this->matriz, 5);

    try {
        $this->ledger->issue($this->product, $this->matriz, 6);
        $this->fail('Expected InsufficientStock.');
    } catch (InsufficientStock $exception) {
        expect($exception->available)->toBe(5)
            ->and($exception->requested)->toBe(6)
            ->and($exception->getMessage())->toContain('disponível 5, solicitado 6');
    }

    expect($this->ledger->balance($this->product, $this->matriz))->toBe(5)
        ->and(StockMovement::query()->count())->toBe(1);
});

it('refuses issuing from a warehouse that never had the product', function () {
    expect(fn () => $this->ledger->issue($this->product, $this->filial, 1))->toThrow(InsufficientStock::class);

    expect($this->ledger->balance($this->product, $this->filial))->toBe(0)
        ->and(StockMovement::query()->count())->toBe(0);
});

it('works from a stale model: the balance is re-read under lock', function () {
    $this->ledger->receive($this->product, $this->matriz, 10);
    $staleLevel = StockLevel::query()->firstOrFail();

    // Two operators issue 7 units each from screens opened at the same time.
    $this->ledger->issue($this->product, $this->matriz, 7);

    expect($staleLevel->quantity)->toBe(10)
        ->and(fn () => $this->ledger->issue($this->product, $this->matriz, 7))->toThrow(InsufficientStock::class)
        ->and($this->ledger->balance($this->product, $this->matriz))->toBe(3);
});

it('locks the balance row before reading it', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = strtolower($query->sql);
    });

    $this->ledger->receive($this->product, $this->matriz, 1);

    $select = collect($queries)->first(fn (string $sql) => str_starts_with($sql, 'select') && str_contains($sql, 'stock_levels'));

    expect($select)->toContain('for update');
})->skip(fn () => DB::getDriverName() === 'sqlite', 'SQLite has no row locks; CI runs this on PostgreSQL.');

it('sets the balance to a physical count with a single adjustment', function () {
    $this->ledger->receive($this->product, $this->matriz, 20);

    $down = $this->ledger->adjust($this->product, $this->matriz, 17, 'Inventário de dezembro');
    $up = $this->ledger->adjust($this->product, $this->matriz, 18, 'Recontagem');

    expect($down?->type)->toBe(StockMovementType::Adjustment)
        ->and($down?->quantity)->toBe(-3)
        ->and($up?->quantity)->toBe(1)
        ->and($this->ledger->balance($this->product, $this->matriz))->toBe(18);
});

it('records nothing when the count matches the books', function () {
    $this->ledger->receive($this->product, $this->matriz, 20);

    expect($this->ledger->adjust($this->product, $this->matriz, 20, 'Inventário'))->toBeNull()
        ->and(StockMovement::query()->count())->toBe(1);
});

it('requires a reason and a non-negative count to adjust', function (int $counted, string $reason) {
    expect(fn () => $this->ledger->adjust($this->product, $this->matriz, $counted, $reason))
        ->toThrow(InvalidStockMovement::class);
})->with([
    'negative count' => [-1, 'Inventário'],
    'blank reason' => [5, '   '],
]);

it('rejects zero and negative quantities', function (string $operation) {
    expect(fn () => $this->ledger->{$operation}($this->product, $this->matriz, 0))->toThrow(InvalidStockMovement::class)
        ->and(fn () => $this->ledger->{$operation}($this->product, $this->matriz, -3))->toThrow(InvalidStockMovement::class);
})->with(['receive', 'issue']);

it('transfers between warehouses as two linked movements', function () {
    $this->ledger->receive($this->product, $this->matriz, 30);

    ['out' => $out, 'in' => $in] = $this->ledger->transfer($this->product, $this->matriz, $this->filial, 12, 'Reforço de loja', $this->user);

    expect($out->type)->toBe(StockMovementType::TransferOut)
        ->and($out->quantity)->toBe(-12)
        ->and($in->type)->toBe(StockMovementType::TransferIn)
        ->and($in->quantity)->toBe(12)
        ->and($out->transfer_id)->not->toBeNull()
        ->and($out->transfer_id)->toBe($in->transfer_id)
        ->and($this->ledger->balance($this->product, $this->matriz))->toBe(18)
        ->and($this->ledger->balance($this->product, $this->filial))->toBe(12);
});

it('transfers all or nothing', function () {
    $this->ledger->receive($this->product, $this->matriz, 5);

    expect(fn () => $this->ledger->transfer($this->product, $this->matriz, $this->filial, 6))->toThrow(InsufficientStock::class);

    expect($this->ledger->balance($this->product, $this->matriz))->toBe(5)
        ->and($this->ledger->balance($this->product, $this->filial))->toBe(0)
        ->and(StockMovement::query()->where('type', StockMovementType::TransferIn)->exists())->toBeFalse()
        ->and(StockMovement::query()->count())->toBe(1);
});

it('rolls back the outgoing leg when the incoming leg fails', function () {
    $this->ledger->receive($this->product, $this->matriz, 5);

    // A failure after the first leg was written (here: the incoming movement cannot be saved).
    StockMovement::creating(function (StockMovement $movement) {
        if ($movement->type === StockMovementType::TransferIn) {
            throw new RuntimeException('disk full');
        }
    });

    expect(fn () => $this->ledger->transfer($this->product, $this->matriz, $this->filial, 2))->toThrow(RuntimeException::class);

    expect($this->ledger->balance($this->product, $this->matriz))->toBe(5)
        ->and(StockMovement::query()->count())->toBe(1);
});

it('refuses a transfer to the same warehouse', function () {
    $this->ledger->receive($this->product, $this->matriz, 5);

    expect(fn () => $this->ledger->transfer($this->product, $this->matriz, $this->matriz->fresh(), 1))
        ->toThrow(InvalidStockMovement::class);
});

it('keeps every balance equal to the sum of its movements', function () {
    $this->ledger->receive($this->product, $this->matriz, 100);
    $this->ledger->issue($this->product, $this->matriz, 13);
    $this->ledger->transfer($this->product, $this->matriz, $this->filial, 40);
    $this->ledger->issue($this->product, $this->filial, 9);
    $this->ledger->adjust($this->product, $this->matriz, 45, 'Inventário');
    $this->ledger->transfer($this->product, $this->filial, $this->matriz, 31);

    foreach ([$this->matriz, $this->filial] as $warehouse) {
        expect($this->ledger->balance($this->product, $warehouse))->toBe(ledgerSum($this->product, $warehouse));
    }

    $last = StockMovement::query()->where('warehouse_id', $this->matriz->id)->latest('id')->firstOrFail();

    expect($last->balance_after)->toBe($this->ledger->balance($this->product, $this->matriz))
        ->and($this->ledger->balance($this->product, $this->matriz))->toBe(76)
        ->and($this->ledger->balance($this->product, $this->filial))->toBe(0);
});

it('refuses to edit or delete movements', function () {
    $movement = $this->ledger->receive($this->product, $this->matriz, 10);

    expect(fn () => $movement->forceFill(['reason' => 'outro'])->save())->toThrow(ImmutableStockMovement::class)
        ->and(fn () => $movement->forceFill(['quantity' => 1000])->save())->toThrow(ImmutableStockMovement::class)
        ->and(fn () => $movement->delete())->toThrow(ImmutableStockMovement::class);

    expect($movement->fresh()?->quantity)->toBe(10);
});

it('blocks raw SQL updates and deletes of movements in the database', function (string $statement) {
    $this->ledger->receive($this->product, $this->matriz, 10);

    expect(fn () => DB::transaction(fn () => DB::statement($statement)))->toThrow(QueryException::class);

    expect(ledgerSum($this->product, $this->matriz))->toBe(10);
})->with([
    'update' => 'UPDATE stock_movements SET quantity = 999',
    'delete' => 'DELETE FROM stock_movements',
])->skip(fn () => DB::getDriverName() !== 'pgsql', 'The append-only trigger is PostgreSQL only.');

it('enforces a non-negative balance in the database as a last line of defense', function () {
    $this->ledger->receive($this->product, $this->matriz, 1);

    expect(fn () => DB::transaction(fn () => DB::table('stock_levels')->update(['quantity' => -1])))
        ->toThrow(QueryException::class);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'CHECK constraints are created on PostgreSQL only.');

it('does not mass assign balances or movements', function () {
    expect(fn () => StockLevel::query()->create(['quantity' => 10]))->toThrow(MassAssignmentException::class)
        ->and(fn () => StockMovement::query()->create(['quantity' => 10]))->toThrow(MassAssignmentException::class);
});

it('refuses mixing records from different companies', function () {
    $other = Tenant::factory()->create();
    $foreignWarehouse = app(CurrentTenant::class)->runAs($other, fn () => Warehouse::factory()->for($other)->create());

    expect(fn () => $this->ledger->receive($this->product, $foreignWarehouse, 1))->toThrow(InvalidStockMovement::class)
        ->and(fn () => $this->ledger->transfer($this->product, $this->matriz, $foreignWarehouse, 1))->toThrow(InvalidStockMovement::class);

    expect(StockLevel::withoutTenancy()->count())->toBe(0);
});

it('keeps stock of one company invisible to another', function () {
    $this->ledger->receive($this->product, $this->matriz, 10);

    $this->actingAs(User::factory()->owner()->create());

    expect(StockLevel::query()->count())->toBe(0)
        ->and(StockMovement::query()->count())->toBe(0)
        ->and(Warehouse::query()->count())->toBe(0);
});
