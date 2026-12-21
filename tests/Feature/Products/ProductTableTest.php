<?php

use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Actions\Purchasing\ReceivePurchaseOrder;
use App\Actions\Purchasing\SubmitPurchaseOrder;
use App\Enums\TenantRole;
use App\Inventory\StockLedger;
use App\Livewire\Products\ProductTable;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->manager = User::factory()->for($this->tenant)->manager()->create();
});

/**
 * @return list<string>
 */
function listedProducts(LengthAwarePaginator $products): array
{
    return $products->getCollection()->map(fn (Product $product) => $product->name)->all();
}

it('lists the company products alphabetically with their supplier count', function () {
    $zeta = Product::factory()->for($this->tenant)->create(['name' => 'Zeta']);
    Product::factory()->for($this->tenant)->create(['name' => 'Alfa']);
    Product::factory()->create(['name' => 'De outra empresa']);
    $zeta->suppliers()->attach(Supplier::factory()->for($this->tenant)->create(), ['cost_cents' => 100, 'lead_time_days' => 1]);

    Livewire::actingAs($this->manager)
        ->test(ProductTable::class)
        ->assertViewHas('products', fn ($products) => listedProducts($products) === ['Alfa', 'Zeta']
            && $products->getCollection()->last()->suppliers_count === 1);
});

it('paginates the list', function () {
    Product::factory()->for($this->tenant)->count(ProductTable::PER_PAGE + 1)->create();

    Livewire::actingAs($this->manager)
        ->test(ProductTable::class)
        ->assertViewHas('products', fn ($products) => $products->count() === ProductTable::PER_PAGE && $products->total() === ProductTable::PER_PAGE + 1);
});

it('searches by name or SKU', function () {
    Product::factory()->for($this->tenant)->create(['name' => 'Fita adesiva', 'sku' => 'FITA-48']);
    Product::factory()->for($this->tenant)->create(['name' => 'Caixa de papelão', 'sku' => 'CX-40']);

    Livewire::actingAs($this->manager)
        ->test(ProductTable::class)
        ->set('search', 'fita')
        ->assertViewHas('products', fn ($products) => listedProducts($products) === ['Fita adesiva'])
        ->set('search', 'cx-40')
        ->assertViewHas('products', fn ($products) => listedProducts($products) === ['Caixa de papelão'])
        ->set('search', 'nada')
        ->assertSee('Nenhum produto encontrado.');
});

it('searches names without regard to accents', function (string $search, array $found) {
    Product::factory()->for($this->tenant)->create(['name' => 'Caixa de papelão']);
    Product::factory()->for($this->tenant)->create(['name' => 'Açúcar orgânico']);
    Product::factory()->for($this->tenant)->create(['name' => 'Cafe torrado']);

    Livewire::actingAs($this->manager)
        ->test(ProductTable::class)
        ->set('search', $search)
        ->assertViewHas('products', fn ($products) => listedProducts($products) === $found);
})->with([
    'typed without accents' => ['papelao', ['Caixa de papelão']],
    'typed with accents, saved without' => ['CAFÉ', ['Cafe torrado']],
    'several accents, upper case' => ['ACUCAR', ['Açúcar orgânico']],
    'wildcards are plain text' => ['c_fe', []],
]);

it('moves a product to the trash and restores it', function () {
    $product = Product::factory()->for($this->tenant)->create(['name' => 'Alfa']);

    $component = Livewire::actingAs($this->manager)
        ->test(ProductTable::class)
        ->call('delete', $product->id)
        ->assertViewHas('products', fn ($products) => $products->total() === 0);

    expect($product->fresh()->trashed())->toBeTrue();

    $component->set('trashed', true)
        ->assertViewHas('products', fn ($products) => listedProducts($products) === ['Alfa'])
        ->call('restore', $product->id)
        ->assertSee('A lixeira está vazia.');

    expect($product->fresh()->trashed())->toBeFalse();
});

it('refuses to delete a product with stock or in an order in progress, and says why', function () {
    $this->actingAs($this->manager);
    $warehouse = Warehouse::factory()->for($this->tenant)->create(['code' => 'MATRIZ']);
    $supplier = Supplier::factory()->for($this->tenant)->create();
    $product = Product::factory()->for($this->tenant)->create(['sku' => 'CX-40']);

    $order = app(CreatePurchaseOrder::class)->handle($supplier, $warehouse, [
        ['product' => $product, 'quantity' => 5, 'unit_cost' => Money::parse('1,00')],
    ]);

    $table = Livewire::test(ProductTable::class)
        ->call('delete', $product->id)
        ->assertSee('CX-40 está em pedido de compra em andamento (PC-000001)');

    app(SubmitPurchaseOrder::class)->handle($order);
    app(ReceivePurchaseOrder::class)->handle($order, [(int) $order->items()->value('id') => 5], (string) Str::uuid());

    $table->call('delete', $product->id)
        ->assertSee('CX-40 ainda tem saldo em MATRIZ')
        ->assertDontSee('em andamento');

    expect($product->fresh()->trashed())->toBeFalse();

    app(StockLedger::class)->issue($product, $warehouse, 5, 'Baixa');

    $table->call('delete', $product->id)->assertHasNoErrors()->assertDontSee('ainda tem saldo');

    expect($product->fresh()->trashed())->toBeTrue();
});

it('locks the zero balances too, so a receipt in progress is waited for', function () {
    $this->actingAs($this->manager);
    $warehouse = Warehouse::factory()->for($this->tenant)->create();
    $product = Product::factory()->for($this->tenant)->create();
    app(StockLedger::class)->receive($product, $warehouse, 5);
    app(StockLedger::class)->issue($product, $warehouse, 5);

    DB::enableQueryLog();
    Livewire::test(ProductTable::class)->call('delete', $product->id)->assertHasNoErrors();

    $balances = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, 'from "stock_levels"'));

    expect($balances)->toHaveCount(1)
        ->and($balances->first())->not->toContain('"quantity"')
        ->and(DB::getDriverName() !== 'pgsql' || str_contains($balances->first(), 'for update'))->toBeTrue();
});

it('re-checks permissions on every action', function (string $action) {
    $product = Product::factory()->for($this->tenant)->create();

    if ($action === 'restore') {
        $product->delete();
    }

    $component = Livewire::actingAs($this->manager)->test(ProductTable::class);

    $this->manager->forceFill(['role' => TenantRole::Operator])->save();

    $component->call($action, $product->id)->assertForbidden();

    expect(Product::withTrashed()->findOrFail($product->id)->trashed())->toBe($action === 'restore');
})->with(['delete', 'restore']);

it('cannot touch products of another company', function (string $action) {
    $foreign = Product::factory()->create();

    if ($action === 'restore') {
        $foreign->delete();
    }

    Livewire::actingAs($this->manager)
        ->test(ProductTable::class)
        ->call($action, $foreign->id)
        ->assertNotFound();

    expect(Product::withoutTenancy()->withTrashed()->findOrFail($foreign->id)->trashed())->toBe($action === 'restore');
})->with(['delete', 'restore']);
