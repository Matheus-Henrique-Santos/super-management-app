<?php

use App\Livewire\Suppliers\SupplierEditor;
use App\Livewire\Suppliers\SupplierTable;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->supplier = Supplier::factory()->for($this->tenant)->create(['trade_name' => 'Paulista Embalagens']);
});

it('sends guests to the login page', function (string $route) {
    $url = $route === 'suppliers.edit' ? route($route, $this->supplier) : route($route);

    $this->get($url)->assertRedirect(route('login'));
})->with(['suppliers.index', 'suppliers.create', 'suppliers.edit']);

it('lets owners and managers use every supplier page', function (string $role) {
    $user = User::factory()->for($this->tenant)->{$role}()->create();

    $this->actingAs($user)->get(route('suppliers.index'))
        ->assertOk()
        ->assertSeeLivewire(SupplierTable::class)
        ->assertSee('Paulista Embalagens')
        ->assertSee('Novo fornecedor');

    $this->actingAs($user)->get(route('suppliers.create'))
        ->assertOk()
        ->assertSeeLivewire(SupplierEditor::class);

    $this->actingAs($user)->get(route('suppliers.edit', $this->supplier))
        ->assertOk()
        ->assertSeeLivewire(SupplierEditor::class)
        ->assertSee('Editar Paulista Embalagens');
})->with(['owner', 'manager']);

it('gives operators a read-only list', function () {
    $operator = User::factory()->for($this->tenant)->operator()->create();

    $this->actingAs($operator)->get(route('suppliers.index'))
        ->assertOk()
        ->assertSee('Paulista Embalagens')
        ->assertDontSee('Novo fornecedor')
        ->assertDontSee('Excluir');

    $this->actingAs($operator)->get(route('suppliers.create'))->assertForbidden();
    $this->actingAs($operator)->get(route('suppliers.edit', $this->supplier))->assertForbidden();
});

it('answers 404 for suppliers of another company', function () {
    $outsider = User::factory()->owner()->create();

    $this->actingAs($outsider)->get(route('suppliers.edit', $this->supplier))->assertNotFound();
    $this->actingAs($outsider)->get(route('suppliers.index'))->assertOk()->assertDontSee('Paulista Embalagens');
});

it('answers 404 when editing a trashed supplier', function () {
    $this->supplier->delete();

    $this->actingAs(User::factory()->for($this->tenant)->owner()->create())
        ->get(route('suppliers.edit', $this->supplier))
        ->assertNotFound();
});

it('links the supplier register from the menu and the dashboard', function () {
    $this->actingAs(User::factory()->for($this->tenant)->operator()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('suppliers.index'))
        ->assertSee('Fornecedores: 1');
});
