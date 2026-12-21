<?php

use App\Enums\TenantRole;
use App\Livewire\Suppliers\SupplierTable;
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
function listedSuppliers(LengthAwarePaginator $suppliers): array
{
    return $suppliers->getCollection()->map(fn (Supplier $supplier) => $supplier->name)->all();
}

it('lists the company suppliers alphabetically', function () {
    Supplier::factory()->for($this->tenant)->create(['name' => 'Zeta Ltda']);
    Supplier::factory()->for($this->tenant)->create(['name' => 'Alfa Ltda']);
    Supplier::factory()->create(['name' => 'Outra Empresa Ltda']);

    Livewire::actingAs($this->manager)
        ->test(SupplierTable::class)
        ->assertViewHas('suppliers', fn ($suppliers) => listedSuppliers($suppliers) === ['Alfa Ltda', 'Zeta Ltda']);
});

it('paginates the list', function () {
    Supplier::factory()->for($this->tenant)->count(SupplierTable::PER_PAGE + 2)->create();

    Livewire::actingAs($this->manager)
        ->test(SupplierTable::class)
        ->assertViewHas('suppliers', fn ($suppliers) => $suppliers->count() === SupplierTable::PER_PAGE && $suppliers->total() === SupplierTable::PER_PAGE + 2);
});

it('searches by name or CNPJ', function () {
    Supplier::factory()->for($this->tenant)->create(['name' => 'Atacadão Paulista Ltda', 'cnpj' => '11222333000181']);
    Supplier::factory()->for($this->tenant)->create(['name' => 'Ferragens Minas S.A.', 'cnpj' => '11444777000161']);

    Livewire::actingAs($this->manager)
        ->test(SupplierTable::class)
        ->set('search', 'ATACAD')
        ->assertViewHas('suppliers', fn ($suppliers) => listedSuppliers($suppliers) === ['Atacadão Paulista Ltda'])
        ->set('search', '11.444.777/0001-61')
        ->assertViewHas('suppliers', fn ($suppliers) => listedSuppliers($suppliers) === ['Ferragens Minas S.A.'])
        ->set('search', 'nada')
        ->assertSee('Nenhum fornecedor encontrado.');
});

it('searches the legal and the trade name without regard to accents', function () {
    Supplier::factory()->for($this->tenant)->create(['name' => 'Laticínios Serra Azul Ltda', 'trade_name' => null]);
    Supplier::factory()->for($this->tenant)->create(['name' => 'JB Comércio Ltda', 'trade_name' => 'Empório São João']);

    Livewire::actingAs($this->manager)
        ->test(SupplierTable::class)
        ->set('search', 'laticinios')
        ->assertViewHas('suppliers', fn ($suppliers) => listedSuppliers($suppliers) === ['Laticínios Serra Azul Ltda'])
        ->set('search', 'emporio sao')
        ->assertViewHas('suppliers', fn ($suppliers) => listedSuppliers($suppliers) === ['JB Comércio Ltda']);
});

it('moves a supplier to the trash and restores it', function () {
    $supplier = Supplier::factory()->for($this->tenant)->create(['name' => 'Alfa Ltda']);

    $component = Livewire::actingAs($this->manager)
        ->test(SupplierTable::class)
        ->call('delete', $supplier->id)
        ->assertViewHas('suppliers', fn ($suppliers) => $suppliers->total() === 0);

    expect($supplier->fresh()->trashed())->toBeTrue();

    $component->set('trashed', true)
        ->assertViewHas('suppliers', fn ($suppliers) => listedSuppliers($suppliers) === ['Alfa Ltda'])
        ->call('restore', $supplier->id)
        ->assertSee('A lixeira está vazia.');

    expect($supplier->fresh()->trashed())->toBeFalse();
});

it('re-checks permissions on every action', function (string $action) {
    $supplier = Supplier::factory()->for($this->tenant)->create();

    if ($action === 'restore') {
        $supplier->delete();
    }

    $component = Livewire::actingAs($this->manager)->test(SupplierTable::class);

    $this->manager->forceFill(['role' => TenantRole::Operator])->save();

    $component->call($action, $supplier->id)->assertForbidden();

    expect(Supplier::withTrashed()->findOrFail($supplier->id)->trashed())->toBe($action === 'restore');
})->with(['delete', 'restore']);

it('cannot touch suppliers of another company', function (string $action) {
    $foreign = Supplier::factory()->create();

    if ($action === 'restore') {
        $foreign->delete();
    }

    Livewire::actingAs($this->manager)
        ->test(SupplierTable::class)
        ->call($action, $foreign->id)
        ->assertNotFound();

    expect(Supplier::withoutTenancy()->withTrashed()->findOrFail($foreign->id)->trashed())->toBe($action === 'restore');
})->with(['delete', 'restore']);
