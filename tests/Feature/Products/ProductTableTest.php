<?php

use App\Enums\TenantRole;
use App\Livewire\Products\ProductTable;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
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
