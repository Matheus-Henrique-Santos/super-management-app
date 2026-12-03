<?php

use App\Enums\BrazilianState;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Support\Cnpj;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->tenantA = Tenant::factory()->create();
    $this->tenantB = Tenant::factory()->create();
    $this->tenancy = app(CurrentTenant::class);
});

it('stores the CNPJ normalized and reads it back as a value object', function () {
    $supplier = $this->tenancy->runAs($this->tenantA, fn () => Supplier::create([
        'name' => 'Laticínios Serra Azul Ltda',
        'cnpj' => '12.abc.345/01de-35',
        'state' => 'PR',
    ]));

    expect(DB::table('suppliers')->value('cnpj'))->toBe('12ABC34501DE35')
        ->and($supplier->fresh()->cnpj)->toBeInstanceOf(Cnpj::class)
        ->and($supplier->fresh()->cnpj->formatted())->toBe('12.ABC.345/01DE-35')
        ->and($supplier->fresh()->state)->toBe(BrazilianState::PR)
        ->and($supplier->tenant_id)->toBe($this->tenantA->id);
});

it('never writes an invalid CNPJ', function () {
    $this->tenancy->runAs($this->tenantA, fn () => Supplier::create(['name' => 'X', 'cnpj' => '11.222.333/0001-00']));
})->throws(InvalidArgumentException::class);

it('lets different companies register the same supplier', function () {
    $this->tenancy->runAs($this->tenantA, fn () => Supplier::create(['name' => 'Fornecedor', 'cnpj' => '11222333000181']));
    $this->tenancy->runAs($this->tenantB, fn () => Supplier::create(['name' => 'Fornecedor', 'cnpj' => '11.222.333/0001-81']));

    expect(Supplier::withoutTenancy()->count())->toBe(2);
});

it('enforces one CNPJ per company in the database, even for trashed suppliers', function () {
    $this->tenancy->runAs($this->tenantA, function () {
        Supplier::create(['name' => 'Primeiro', 'cnpj' => '11222333000181'])->delete();
        Supplier::create(['name' => 'Segundo', 'cnpj' => '11222333000181']);
    });
})->throws(UniqueConstraintViolationException::class);

it('keeps suppliers of other companies out of reach', function () {
    $supplierB = Supplier::factory()->for($this->tenantB)->create();

    $this->tenancy->runAs($this->tenantA, function () use ($supplierB) {
        expect(Supplier::find($supplierB->id))->toBeNull()
            ->and(Supplier::withTrashed()->count())->toBe(0);
    });
});

it('searches by legal name, trade name or CNPJ in any format', function () {
    $this->tenancy->runAs($this->tenantA, function () {
        Supplier::factory()->for($this->tenantA)->create(['name' => 'Atacadão Paulista Ltda', 'trade_name' => 'Paulista Embalagens', 'cnpj' => '11222333000181']);
        Supplier::factory()->for($this->tenantA)->create(['name' => 'Ferragens Minas S.A.', 'trade_name' => null, 'cnpj' => '11444777000161']);

        $search = fn (string $term) => Supplier::query()->search($term)->orderBy('name')->pluck('name')->all();

        expect($search('paulista'))->toBe(['Atacadão Paulista Ltda'])
            ->and($search('embalagens'))->toBe(['Atacadão Paulista Ltda'])
            ->and($search('ferragens'))->toBe(['Ferragens Minas S.A.'])
            ->and($search('11.444.777'))->toBe(['Ferragens Minas S.A.'])
            ->and($search('0001-81'))->toBe(['Atacadão Paulista Ltda'])
            ->and($search('   '))->toHaveCount(2)
            ->and($search('inexistente'))->toBe([]);
    });
});

it('shows the trade name when there is one', function () {
    expect((new Supplier(['name' => 'Razão Ltda', 'trade_name' => 'Fantasia']))->displayName())->toBe('Fantasia')
        ->and((new Supplier(['name' => 'Razão Ltda']))->displayName())->toBe('Razão Ltda');
});
