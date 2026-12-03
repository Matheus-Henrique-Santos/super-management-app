<?php

use App\Enums\StockMovementType;
use App\Inventory\StockLedger;
use App\Livewire\Stock\StockBoard;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use Livewire\Livewire;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->operator = User::factory()->for($this->tenant)->operator()->create();
    $this->manager = User::factory()->for($this->tenant)->manager()->create();
    $this->matriz = Warehouse::factory()->for($this->tenant)->create(['code' => 'MATRIZ']);
    $this->loja = Warehouse::factory()->for($this->tenant)->create(['code' => 'LOJA']);
    $this->product = Product::factory()->for($this->tenant)->create(['name' => 'Fita adesiva', 'sku' => 'FITA-48', 'min_stock' => 10, 'max_stock' => 50]);
    $this->ledger = app(StockLedger::class);
});

function stockBoard(User $user, array $query = []): mixed
{
    return Livewire::withQueryParams($query)->actingAs($user)->test(StockBoard::class);
}

it('opens the stock page for every role', function () {
    $this->actingAs($this->operator)->get(route('stock.index'))
        ->assertOk()
        ->assertSeeLivewire(StockBoard::class)
        ->assertSee('Saldo em LOJA');
});

it('explains what to do when the company has no warehouse yet', function () {
    $owner = User::factory()->owner()->create();

    $this->actingAs($owner)->get(route('stock.index'))->assertOk()->assertSee('Cadastre a primeira filial');
});

it('shows the balance of the selected warehouse and flags products below the minimum', function () {
    $this->ledger->receive($this->product, $this->matriz, 4);
    $this->ledger->receive($this->product, $this->loja, 30);

    stockBoard($this->operator, ['filial' => $this->matriz->id])
        ->assertSet('warehouseId', $this->matriz->id)
        ->assertSee('4 '.$this->product->unit->value)
        ->assertSee('Abaixo do mínimo')
        ->set('warehouseId', $this->loja->id)
        ->assertSee('30 '.$this->product->unit->value)
        ->assertDontSee('Abaixo do mínimo');
});

it('falls back to the first warehouse when the URL points elsewhere', function () {
    $foreign = Warehouse::factory()->create(['code' => 'ALHEIA']);

    stockBoard($this->operator, ['filial' => $foreign->id])
        ->assertSet('warehouseId', $this->loja->id)
        ->assertDontSee('ALHEIA');
});

it('records a receipt with the user who did it', function () {
    stockBoard($this->operator, ['filial' => $this->matriz->id])
        ->set('form.operation', 'receipt')
        ->set('form.productId', (string) $this->product->id)
        ->set('form.quantity', '12')
        ->set('form.reason', 'NF 1234')
        ->call('record')
        ->assertHasNoErrors()
        ->assertSet('form.quantity', '')
        ->assertSee('Entrada de Fita adesiva registrada.')
        ->assertSee('NF 1234');

    $movement = StockMovement::query()->sole();

    expect($movement->type)->toBe(StockMovementType::Receipt)
        ->and($movement->quantity)->toBe(12)
        ->and($movement->user_id)->toBe($this->operator->id)
        ->and($this->ledger->balance($this->product, $this->matriz))->toBe(12);
});

it('shows a friendly error instead of going negative', function () {
    $this->ledger->receive($this->product, $this->matriz, 3);

    stockBoard($this->operator, ['filial' => $this->matriz->id])
        ->set('form.operation', 'issue')
        ->set('form.productId', (string) $this->product->id)
        ->set('form.quantity', '5')
        ->call('record')
        ->assertHasErrors('form.quantity')
        ->assertSee('Saldo insuficiente');

    expect($this->ledger->balance($this->product, $this->matriz))->toBe(3);
});

it('transfers to another warehouse of the company', function () {
    $this->ledger->receive($this->product, $this->matriz, 20);

    stockBoard($this->operator, ['filial' => $this->matriz->id])
        ->set('form.operation', 'transfer')
        ->set('form.productId', (string) $this->product->id)
        ->set('form.quantity', '8')
        ->set('form.targetWarehouseId', (string) $this->loja->id)
        ->call('record')
        ->assertHasNoErrors();

    expect($this->ledger->balance($this->product, $this->matriz))->toBe(12)
        ->and($this->ledger->balance($this->product, $this->loja))->toBe(8);
});

it('validates the movement form', function (array $fields, string $error) {
    $foreignProduct = Product::factory()->create();
    $foreignWarehouse = Warehouse::factory()->create();

    $fields = array_map(fn ($value) => match ($value) {
        'own-product' => (string) $this->product->id,
        'foreign-product' => (string) $foreignProduct->id,
        'same-warehouse' => (string) $this->matriz->id,
        'foreign-warehouse' => (string) $foreignWarehouse->id,
        default => $value,
    }, $fields);

    $component = stockBoard($this->manager, ['filial' => $this->matriz->id]);

    foreach (array_merge(['operation' => 'receipt', 'productId' => 'own-product', 'quantity' => '1'], $fields) as $field => $value) {
        $component->set("form.{$field}", $value === 'own-product' ? (string) $this->product->id : $value);
    }

    $component->call('record')->assertHasErrors($error);

    expect(StockMovement::query()->count())->toBe(0);
})->with([
    'unknown operation' => [['operation' => 'gift'], 'form.operation'],
    'missing product' => [['productId' => ''], 'form.productId'],
    'product of another company' => [['productId' => 'foreign-product'], 'form.productId'],
    'zero quantity' => [['quantity' => '0'], 'form.quantity'],
    'fractional quantity' => [['quantity' => '1.5'], 'form.quantity'],
    'transfer without destination' => [['operation' => 'transfer'], 'form.targetWarehouseId'],
    'transfer to the same warehouse' => [['operation' => 'transfer', 'targetWarehouseId' => 'same-warehouse'], 'form.targetWarehouseId'],
    'transfer to another company' => [['operation' => 'transfer', 'targetWarehouseId' => 'foreign-warehouse'], 'form.targetWarehouseId'],
    'adjustment without reason' => [['operation' => 'adjustment'], 'form.reason'],
]);

it('lets managers adjust to a physical count', function () {
    $this->ledger->receive($this->product, $this->matriz, 20);

    stockBoard($this->manager, ['filial' => $this->matriz->id])
        ->assertSee('Ajuste de inventário')
        ->set('form.operation', 'adjustment')
        ->set('form.productId', (string) $this->product->id)
        ->set('form.quantity', '17')
        ->set('form.reason', 'Inventário de dezembro')
        ->call('record')
        ->assertHasNoErrors();

    expect($this->ledger->balance($this->product, $this->matriz))->toBe(17);
});

it('does not let operators adjust stock', function () {
    $this->ledger->receive($this->product, $this->matriz, 20);

    stockBoard($this->operator, ['filial' => $this->matriz->id])
        ->assertDontSee('Ajuste de inventário')
        ->set('form.operation', 'adjustment')
        ->set('form.productId', (string) $this->product->id)
        ->set('form.quantity', '0')
        ->set('form.reason', 'Sumiu tudo')
        ->call('record')
        ->assertForbidden();

    expect($this->ledger->balance($this->product, $this->matriz))->toBe(20);
});

it('lists the latest movements of the warehouse only', function () {
    $this->ledger->receive($this->product, $this->matriz, 5, 'Entrada na matriz');
    $this->ledger->receive($this->product, $this->loja, 7, 'Entrada na loja');

    stockBoard($this->operator, ['filial' => $this->matriz->id])
        ->assertSee('Entrada na matriz')
        ->assertDontSee('Entrada na loja');
});
