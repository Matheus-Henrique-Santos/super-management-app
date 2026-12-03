<?php

use App\Livewire\Products\ProductEditor;
use App\Livewire\Products\ProductTable;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->product = Product::factory()->for($this->tenant)->create(['name' => 'Caixa de papelão 40x30', 'price_cents' => 1990]);
});

it('sends guests to the login page', function (string $route) {
    $url = $route === 'products.edit' ? route($route, $this->product) : route($route);

    $this->get($url)->assertRedirect(route('login'));
})->with(['products.index', 'products.create', 'products.edit']);

it('lets owners and managers use every product page', function (string $role) {
    $user = User::factory()->for($this->tenant)->{$role}()->create();

    $this->actingAs($user)->get(route('products.index'))
        ->assertOk()
        ->assertSeeLivewire(ProductTable::class)
        ->assertSee('Caixa de papelão 40x30')
        ->assertSee('R$ 19,90')
        ->assertSee('Novo produto');

    $this->actingAs($user)->get(route('products.create'))
        ->assertOk()
        ->assertSeeLivewire(ProductEditor::class);

    $this->actingAs($user)->get(route('products.edit', $this->product))
        ->assertOk()
        ->assertSeeLivewire(ProductEditor::class)
        ->assertSee('Editar Caixa de papelão 40x30');
})->with(['owner', 'manager']);

it('gives operators a read-only list', function () {
    $operator = User::factory()->for($this->tenant)->operator()->create();

    $this->actingAs($operator)->get(route('products.index'))
        ->assertOk()
        ->assertSee('Caixa de papelão 40x30')
        ->assertDontSee('Novo produto')
        ->assertDontSee('Excluir');

    $this->actingAs($operator)->get(route('products.create'))->assertForbidden();
    $this->actingAs($operator)->get(route('products.edit', $this->product))->assertForbidden();
});

it('answers 404 for products of another company or in the trash', function () {
    $outsider = User::factory()->owner()->create();

    $this->actingAs($outsider)->get(route('products.edit', $this->product))->assertNotFound();
    $this->actingAs($outsider)->get(route('products.index'))->assertOk()->assertDontSee('Caixa de papelão 40x30');

    $this->product->delete();

    $this->actingAs(User::factory()->for($this->tenant)->owner()->create())
        ->get(route('products.edit', $this->product))
        ->assertNotFound();
});

it('links the catalog from the menu and the dashboard', function () {
    $this->actingAs(User::factory()->for($this->tenant)->operator()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('products.index'))
        ->assertSee('Produtos: 1');
});
