<?php

use App\Enums\BrazilianState;
use App\Enums\TenantRole;
use App\Livewire\Suppliers\SupplierEditor;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->owner = User::factory()->for($this->tenant)->owner()->create();
});

function fillSupplierForm(mixed $component, array $overrides = []): mixed
{
    $fields = array_merge([
        'name' => '  Atacadão Paulista de Embalagens Ltda ',
        'tradeName' => 'Paulista Embalagens',
        'cnpj' => '11.222.333/0001-81',
        'email' => ' Compras@Paulista.example ',
        'phone' => '(11) 3333-4444',
        'city' => 'São Paulo',
        'state' => 'SP',
    ], $overrides);

    foreach ($fields as $field => $value) {
        $component->set("form.{$field}", $value);
    }

    return $component;
}

it('registers a supplier in the current company', function () {
    fillSupplierForm(Livewire::actingAs($this->owner)->test(SupplierEditor::class))
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('suppliers.index'));

    $supplier = Supplier::sole();

    expect($supplier->tenant_id)->toBe($this->tenant->id)
        ->and($supplier->name)->toBe('Atacadão Paulista de Embalagens Ltda')
        ->and($supplier->trade_name)->toBe('Paulista Embalagens')
        ->and($supplier->cnpj->value)->toBe('11222333000181')
        ->and($supplier->email)->toBe('compras@paulista.example')
        ->and($supplier->state)->toBe(BrazilianState::SP)
        ->and(session('status'))->toBe('Fornecedor "Paulista Embalagens" cadastrado.');
});

it('accepts an alphanumeric CNPJ and leaves optional fields empty', function () {
    fillSupplierForm(Livewire::actingAs($this->owner)->test(SupplierEditor::class), [
        'tradeName' => '', 'cnpj' => '12.abc.345/01de-35', 'email' => '', 'phone' => '', 'city' => '', 'state' => '',
    ])->call('save')->assertHasNoErrors();

    $supplier = Supplier::sole();

    expect($supplier->cnpj->value)->toBe('12ABC34501DE35')
        ->and($supplier->trade_name)->toBeNull()
        ->and($supplier->email)->toBeNull()
        ->and($supplier->state)->toBeNull();
});

it('validates the form', function (string $field, mixed $value) {
    fillSupplierForm(Livewire::actingAs($this->owner)->test(SupplierEditor::class), [$field => $value])
        ->call('save')
        ->assertHasErrors("form.{$field}")
        ->assertNoRedirect();

    expect(Supplier::count())->toBe(0);
})->with([
    'missing name' => ['name', '   '],
    'name too long' => ['name', str_repeat('a', 151)],
    'missing CNPJ' => ['cnpj', ''],
    'CNPJ with wrong check digits' => ['cnpj', '11.222.333/0001-82'],
    'CNPJ with repeated digits' => ['cnpj', '11.111.111/1111-11'],
    'invalid e-mail' => ['email', 'not-an-email'],
    'phone with letters' => ['phone', '11 9999-ABCD'],
    'unknown UF' => ['state', 'XX'],
]);

it('rejects a CNPJ already registered in the company, even in the trash', function (bool $trashed) {
    $existing = Supplier::factory()->for($this->tenant)->create(['cnpj' => '11222333000181']);

    if ($trashed) {
        $existing->delete();
    }

    fillSupplierForm(Livewire::actingAs($this->owner)->test(SupplierEditor::class), ['cnpj' => '11222333000181'])
        ->call('save')
        ->assertHasErrors(['form.cnpj'])
        ->assertSee('restaure-o na lixeira');

    expect(Supplier::withTrashed()->count())->toBe(1);
})->with(['active' => false, 'trashed' => true]);

it('accepts a CNPJ that only another company has registered', function () {
    Supplier::factory()->create(['cnpj' => '11222333000181']);

    fillSupplierForm(Livewire::actingAs($this->owner)->test(SupplierEditor::class))
        ->call('save')
        ->assertHasNoErrors();

    expect(Supplier::withoutTenancy()->where('cnpj', '11222333000181')->count())->toBe(2);
});

it('edits a supplier keeping its own CNPJ', function () {
    $supplier = Supplier::factory()->for($this->tenant)->create(['cnpj' => '11222333000181', 'trade_name' => 'Antigo']);

    Livewire::actingAs($this->owner)
        ->test(SupplierEditor::class, ['supplier' => $supplier])
        ->assertSet('form.cnpj', '11.222.333/0001-81')
        ->assertSet('form.tradeName', 'Antigo')
        ->set('form.tradeName', 'Novo Nome')
        ->set('form.cnpj', '11222333000181')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('suppliers.index'));

    expect($supplier->fresh()->trade_name)->toBe('Novo Nome')
        ->and(Supplier::count())->toBe(1)
        ->and(session('status'))->toBe('Fornecedor "Novo Nome" atualizado.');
});

it('cannot take the CNPJ of another supplier when editing', function () {
    Supplier::factory()->for($this->tenant)->create(['cnpj' => '11444777000161']);
    $supplier = Supplier::factory()->for($this->tenant)->create(['cnpj' => '11222333000181']);

    Livewire::actingAs($this->owner)
        ->test(SupplierEditor::class, ['supplier' => $supplier])
        ->set('form.cnpj', '11.444.777/0001-61')
        ->call('save')
        ->assertHasErrors(['form.cnpj']);

    expect($supplier->fresh()->cnpj->value)->toBe('11222333000181');
});

it('forbids operators from creating or editing', function () {
    $operator = User::factory()->for($this->tenant)->operator()->create();
    $supplier = Supplier::factory()->for($this->tenant)->create();

    Livewire::actingAs($operator)->test(SupplierEditor::class)->assertForbidden();
    Livewire::actingAs($operator)->test(SupplierEditor::class, ['supplier' => $supplier])->assertForbidden();
});

it('re-checks permissions when saving', function () {
    $manager = User::factory()->for($this->tenant)->manager()->create();

    $component = fillSupplierForm(Livewire::actingAs($manager)->test(SupplierEditor::class));

    $manager->forceFill(['role' => TenantRole::Operator])->save();

    $component->call('save')->assertForbidden();

    expect(Supplier::count())->toBe(0);
});
