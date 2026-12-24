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

it('pages through every movement of the warehouse, apart from the balances', function () {
    foreach (range(1, StockBoard::MOVEMENTS_PER_PAGE + 1) as $i) {
        $this->ledger->receive($this->product, $this->matriz, 1, "Lançamento nº {$i}.");
    }

    stockBoard($this->operator, ['filial' => $this->matriz->id])
        ->assertSee('Mostrando 1–10 de 11')
        ->assertSee('Lançamento nº 11.')
        ->assertDontSee('Lançamento nº 1.')
        ->call('gotoPage', 2, StockBoard::MOVEMENTS_PAGE)
        ->assertSee('Lançamento nº 1.')
        ->assertDontSee('Lançamento nº 11.')
        ->assertViewHas('products', fn ($products) => $products->currentPage() === 1)
        // A new movement is shown right away, on the first page.
        ->set('form.productId', (string) $this->product->id)
        ->set('form.quantity', '1')
        ->set('form.reason', 'Lançamento novo')
        ->call('record')
        ->assertHasNoErrors()
        ->assertSee('Lançamento novo');
});

it('filters the movements by product, deleted ones included', function () {
    $other = Product::factory()->for($this->tenant)->create(['name' => 'Cola branca', 'sku' => 'COLA']);
    Product::factory()->for($this->tenant)->create(['name' => 'Nunca movimentado', 'sku' => 'PARADO']);
    $this->ledger->receive($this->product, $this->matriz, 5, 'Entrada da fita');
    $this->ledger->receive($other, $this->matriz, 3, 'Entrada da cola');
    $this->ledger->issue($other, $this->matriz, 3, 'Baixa da cola');
    $other->delete();

    stockBoard($this->operator, ['filial' => $this->matriz->id])
        ->assertViewHas('movementProducts', fn ($products) => $products->modelKeys() === [$other->id, $this->product->id])
        ->assertSee('COLA — Cola branca (excluído)')
        ->set('movementProduct', (string) $other->id)
        ->assertSee('Baixa da cola')
        ->assertDontSee('Entrada da fita')
        // The filter stays when switching branches, where this product never was.
        ->set('warehouseId', $this->loja->id)
        ->assertSee('Nenhuma movimentação deste produto nesta filial.')
        ->set('movementProduct', '')
        ->assertSee('Nenhuma movimentação registrada nesta filial.');
});

it('ignores a product filter of another company or that is not a product', function (string $filter) {
    $foreign = Product::factory()->create(['name' => 'Produto alheio']);
    $this->ledger->receive($this->product, $this->matriz, 5, 'Entrada da fita');

    $component = stockBoard($this->operator, ['filial' => $this->matriz->id, 'produto' => $filter === 'foreign' ? (string) $foreign->id : $filter])
        ->assertOk()
        ->assertDontSee('Produto alheio');

    $filter === 'foreign' ? $component->assertDontSee('Entrada da fita') : $component->assertSee('Entrada da fita');
})->with(['foreign', 'abc']);

it('searches the balance with a visible label and clears every filter at once', function () {
    $other = Product::factory()->for($this->tenant)->create(['name' => 'Cola branca', 'sku' => 'COLA']);
    $this->ledger->receive($this->product, $this->matriz, 5, 'Entrada da fita');
    $this->ledger->receive($other, $this->matriz, 3, 'Entrada da cola');

    stockBoard($this->operator, ['filial' => $this->matriz->id])
        ->assertSeeHtml('<label for="stock-search">Buscar produto</label>')
        ->assertDontSee('Limpar filtros')
        ->set('search', 'inexistente')
        ->assertSee('Nenhum produto encontrado para “inexistente”.')
        ->assertSee('Limpar filtros')
        ->set('search', 'FITA')
        ->set('movementProduct', (string) $this->product->id)
        ->assertDontSee('Entrada da cola')
        ->assertDontSeeHtml('<td data-label="Produto">Cola branca</td>')
        ->call('clearFilters')
        ->assertSet('search', '')
        ->assertSet('movementProduct', '')
        ->assertSeeHtml('<td data-label="Produto">Cola branca</td>')
        ->assertSee('Entrada da cola')
        ->assertDontSee('Limpar filtros');
});

it('goes back to the first page of the balance and of the movements when clearing', function () {
    Product::factory()->for($this->tenant)->count(StockBoard::PER_PAGE)->create();

    stockBoard($this->operator, ['filial' => $this->matriz->id, 'busca' => 'a', 'page' => 2, StockBoard::MOVEMENTS_PAGE => 2])
        ->assertSet('paginators.page', 2)
        ->assertSet('paginators.'.StockBoard::MOVEMENTS_PAGE, 2)
        ->call('clearFilters')
        ->assertSet('paginators.page', 1)
        ->assertSet('paginators.'.StockBoard::MOVEMENTS_PAGE, 1);
});
