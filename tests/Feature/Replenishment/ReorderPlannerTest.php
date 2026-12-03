<?php

use App\Actions\Catalog\SyncProductSuppliers;
use App\Actions\Purchasing\CancelPurchaseOrder;
use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Actions\Purchasing\ReceivePurchaseOrder;
use App\Actions\Purchasing\SubmitPurchaseOrder;
use App\Inventory\StockLedger;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Purchasing\Replenishment\ReorderPlanner;
use App\Purchasing\Replenishment\ReorderSuggestion;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->actingAs(User::factory()->for($this->tenant)->manager()->create());

    $this->matriz = Warehouse::factory()->for($this->tenant)->create(['code' => 'MATRIZ']);
    $this->loja = Warehouse::factory()->for($this->tenant)->create(['code' => 'LOJA']);
    $this->paulista = Supplier::factory()->for($this->tenant)->create();
    $this->central = Supplier::factory()->for($this->tenant)->create();

    $this->caixa = Product::factory()->for($this->tenant)->create(['sku' => 'CX-40', 'min_stock' => 50, 'max_stock' => 200]);

    app(SyncProductSuppliers::class)->handle($this->caixa, [
        $this->paulista->id => ['cost' => Money::parse('4,10'), 'lead_time_days' => 3],
        $this->central->id => ['cost' => Money::parse('3,90'), 'lead_time_days' => 7],
    ]);

    $this->ledger = app(StockLedger::class);
    $this->planner = app(ReorderPlanner::class);
});

/**
 * @return array<string, ReorderSuggestion> keyed by "WAREHOUSE/SKU"
 */
function suggestions(object $test, ?Warehouse $warehouse = null): array
{
    return $test->planner->suggest($test->tenant, $warehouse)
        ->keyBy(fn (ReorderSuggestion $s): string => "{$s->warehouse->code}/{$s->product->sku}")
        ->all();
}

function openOrder(object $test, Product $product, int $quantity, ?Warehouse $warehouse = null, bool $submit = true): PurchaseOrder
{
    $order = app(CreatePurchaseOrder::class)->handle($test->central, $warehouse ?? $test->matriz, [
        ['product' => $product, 'quantity' => $quantity],
    ]);

    return $submit ? app(SubmitPurchaseOrder::class)->handle($order) : $order;
}

it('suggests refilling every warehouse below the minimum up to the maximum', function () {
    $this->ledger->receive($this->caixa, $this->matriz, 30);

    $found = suggestions($this);

    expect($found)->toHaveKeys(['LOJA/CX-40', 'MATRIZ/CX-40'])
        ->and(array_keys($found))->toBe(['LOJA/CX-40', 'MATRIZ/CX-40'])
        ->and($found['MATRIZ/CX-40']->balance)->toBe(30)
        ->and($found['MATRIZ/CX-40']->quantity)->toBe(170)
        ->and($found['MATRIZ/CX-40']->shortage())->toBe(20)
        ->and($found['LOJA/CX-40']->balance)->toBe(0)
        ->and($found['LOJA/CX-40']->quantity)->toBe(200);
});

it('refills up to the minimum when the product has no maximum', function () {
    $this->caixa->update(['max_stock' => null]);
    $this->ledger->receive($this->caixa, $this->matriz, 10);

    expect(suggestions($this, $this->matriz)['MATRIZ/CX-40']->quantity)->toBe(40);
});

it('suggests nothing at or above the minimum', function () {
    $this->ledger->receive($this->caixa, $this->matriz, 50);

    expect(suggestions($this, $this->matriz))->toBe([]);
});

it('ignores products without a minimum and products in the trash', function () {
    Product::factory()->for($this->tenant)->create(['sku' => 'SEM-MIN', 'min_stock' => 0, 'max_stock' => 10]);
    Product::factory()->for($this->tenant)->create(['sku' => 'LIXO', 'min_stock' => 5, 'max_stock' => 10])->delete();

    expect(array_keys(suggestions($this)))->toBe(['LOJA/CX-40', 'MATRIZ/CX-40']);
});

it('picks the cheapest active supplier, breaking ties by lead time', function () {
    expect(suggestions($this, $this->matriz)['MATRIZ/CX-40'])
        ->supplier->id->toBe($this->central->id)
        ->unitCost->cents->toBe(390)
        ->leadTimeDays->toBe(7)
        ->and(suggestions($this, $this->matriz)['MATRIZ/CX-40']->total()?->cents)->toBe(200 * 390);

    $rapida = Supplier::factory()->for($this->tenant)->create();
    app(SyncProductSuppliers::class)->handle($this->caixa, [
        $this->paulista->id => ['cost' => Money::parse('4,10'), 'lead_time_days' => 3],
        $this->central->id => ['cost' => Money::parse('3,90'), 'lead_time_days' => 7],
        $rapida->id => ['cost' => Money::parse('3,90'), 'lead_time_days' => 2],
    ]);

    expect(suggestions($this, $this->matriz)['MATRIZ/CX-40']->supplier->id)->toBe($rapida->id);

    $rapida->delete();
    $this->central->delete();

    expect(suggestions($this, $this->matriz)['MATRIZ/CX-40'])
        ->supplier->id->toBe($this->paulista->id)
        ->unitCost->cents->toBe(410);
});

it('still reports a shortage of a product nobody supplies', function () {
    Product::factory()->for($this->tenant)->create(['sku' => 'ORFAO', 'min_stock' => 5, 'max_stock' => 8]);

    expect(suggestions($this, $this->matriz)['MATRIZ/ORFAO'])
        ->quantity->toBe(8)
        ->supplier->toBeNull()
        ->unitCost->toBeNull()
        ->and(suggestions($this, $this->matriz)['MATRIZ/ORFAO']->total())->toBeNull();
});

it('suggests nothing when an open order already covers the shortage', function () {
    $this->ledger->receive($this->caixa, $this->matriz, 30);
    openOrder($this, $this->caixa, 20);

    expect(suggestions($this, $this->matriz))->toBe([]);
});

it('only subtracts what open orders still have to deliver, in the same warehouse', function () {
    $order = openOrder($this, $this->caixa, 40);
    openOrder($this, $this->caixa, 500, $this->loja);

    app(ReceivePurchaseOrder::class)->handle($order, [$order->items()->value('id') => 15], (string) Str::uuid());

    // Balance 15 + 25 still pending = 40 < 50: refill up to 200.
    expect(suggestions($this, $this->matriz)['MATRIZ/CX-40'])
        ->balance->toBe(15)
        ->incoming->toBe(25)
        ->quantity->toBe(160)
        ->and(suggestions($this, $this->loja))->toBe([]);
});

it('counts drafts as covered but not cancelled orders', function () {
    openOrder($this, $this->caixa, 200, submit: false);

    expect(suggestions($this, $this->matriz))->toBe([]);

    app(CancelPurchaseOrder::class)->handle(PurchaseOrder::query()->sole());

    expect(suggestions($this, $this->matriz)['MATRIZ/CX-40']->incoming)->toBe(0);
});

it('never mixes in other companies', function () {
    $other = Tenant::factory()->create();
    [$otherWarehouse, $otherProduct] = app(CurrentTenant::class)->runAs($other, fn () => [
        Warehouse::factory()->for($other)->create(['code' => 'MATRIZ']),
        Product::factory()->for($other)->create(['sku' => 'CX-40', 'min_stock' => 999, 'max_stock' => 1000]),
    ]);

    $found = $this->planner->suggest($this->tenant);

    expect($found)->toHaveCount(2)
        ->and($found->pluck('warehouse.id')->all())->not->toContain($otherWarehouse->id)
        ->and($found->pluck('product.id')->all())->not->toContain($otherProduct->id)
        ->and($this->planner->suggest($other))->toHaveCount(1);
});
