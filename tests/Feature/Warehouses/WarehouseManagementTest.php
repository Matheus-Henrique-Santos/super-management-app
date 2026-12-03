<?php

use App\Enums\BrazilianState;
use App\Inventory\StockLedger;
use App\Livewire\Warehouses\WarehouseEditor;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use Livewire\Livewire;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->warehouse = Warehouse::factory()->for($this->tenant)->create(['code' => 'MATRIZ', 'name' => 'Matriz']);
});

it('sends guests to the login page', function (string $route) {
    $url = $route === 'warehouses.edit' ? route($route, $this->warehouse) : route($route);

    $this->get($url)->assertRedirect(route('login'));
})->with(['warehouses.index', 'warehouses.create', 'warehouses.edit', 'stock.index']);

it('lists the warehouses with how much stock each one holds', function () {
    $owner = User::factory()->for($this->tenant)->owner()->create();
    $product = Product::factory()->for($this->tenant)->create();
    Warehouse::factory()->create(['code' => 'OUTRA', 'name' => 'De outra empresa']);
    app(StockLedger::class)->receive($product, $this->warehouse, 25);

    $this->actingAs($owner)->get(route('warehouses.index'))
        ->assertOk()
        ->assertSee('MATRIZ')
        ->assertSee('Matriz')
        ->assertSeeInOrder(['MATRIZ', 'Matriz', '1', '25'])
        ->assertSee('Nova filial')
        ->assertDontSee('De outra empresa');
});

it('lets owners and managers register and edit warehouses', function (string $role) {
    $user = User::factory()->for($this->tenant)->{$role}()->create();

    $this->actingAs($user)->get(route('warehouses.create'))->assertOk()->assertSeeLivewire(WarehouseEditor::class);
    $this->actingAs($user)->get(route('warehouses.edit', $this->warehouse))->assertOk()->assertSee('Editar filial MATRIZ');
})->with(['owner', 'manager']);

it('gives operators a read-only warehouse list', function () {
    $operator = User::factory()->for($this->tenant)->operator()->create();

    $this->actingAs($operator)->get(route('warehouses.index'))->assertOk()->assertSee('MATRIZ')->assertDontSee('Nova filial');
    $this->actingAs($operator)->get(route('warehouses.create'))->assertForbidden();
    $this->actingAs($operator)->get(route('warehouses.edit', $this->warehouse))->assertForbidden();

    Livewire::actingAs($operator)->test(WarehouseEditor::class)->assertForbidden();
});

it('answers 404 for warehouses of another company', function () {
    $this->actingAs(User::factory()->owner()->create())
        ->get(route('warehouses.edit', $this->warehouse))
        ->assertNotFound();
});

it('registers a warehouse with a normalized code', function () {
    $owner = User::factory()->for($this->tenant)->owner()->create();

    Livewire::actingAs($owner)->test(WarehouseEditor::class)
        ->set('form.code', ' cd sul ')
        ->set('form.name', ' Centro de distribuição ')
        ->set('form.city', 'Curitiba')
        ->set('form.state', 'PR')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('warehouses.index'));

    $warehouse = Warehouse::query()->where('code', 'CD-SUL')->sole();

    expect($warehouse->tenant_id)->toBe($this->tenant->id)
        ->and($warehouse->name)->toBe('Centro de distribuição')
        ->and($warehouse->state)->toBe(BrazilianState::PR)
        ->and(session('status'))->toBe('Filial CD-SUL cadastrada.');
});

it('validates the warehouse form', function (array $fields, string $error) {
    $owner = User::factory()->for($this->tenant)->owner()->create();
    $component = Livewire::actingAs($owner)->test(WarehouseEditor::class);

    foreach (array_merge(['code' => 'LOJA-1', 'name' => 'Loja 1'], $fields) as $field => $value) {
        $component->set("form.{$field}", $value);
    }

    $component->call('save')->assertHasErrors($error);

    expect(Warehouse::query()->count())->toBe(1);
})->with([
    'missing code' => [['code' => ''], 'form.code'],
    'invalid code' => [['code' => 'LOJA#1'], 'form.code'],
    'duplicated code' => [['code' => 'matriz'], 'form.code'],
    'missing name' => [['name' => ''], 'form.name'],
    'unknown state' => [['state' => 'XX'], 'form.state'],
]);

it('allows the same code in another company and keeps the code when editing', function () {
    $owner = User::factory()->for($this->tenant)->owner()->create();
    $outsider = User::factory()->owner()->create();

    Livewire::actingAs($outsider)->test(WarehouseEditor::class)
        ->set('form.code', 'MATRIZ')
        ->set('form.name', 'Matriz da outra empresa')
        ->call('save')
        ->assertHasNoErrors();

    Livewire::actingAs($owner)->test(WarehouseEditor::class, ['warehouse' => $this->warehouse])
        ->assertSet('form.code', 'MATRIZ')
        ->set('form.name', 'Matriz São Paulo')
        ->call('save')
        ->assertHasNoErrors();

    expect($this->warehouse->fresh()?->name)->toBe('Matriz São Paulo');
});
