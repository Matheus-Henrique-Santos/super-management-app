<?php

use App\Enums\BrazilianState;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Tenancy\Exceptions\TenancyViolation;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\UniqueConstraintViolationException;

it('normalizes the code', function (string $typed, string $stored) {
    $warehouse = Warehouse::factory()->create(['code' => $typed]);

    expect($warehouse->code)->toBe($stored)
        ->and($warehouse->fresh()?->code)->toBe($stored);
})->with([
    'lower case' => ['matriz', 'MATRIZ'],
    'spaces' => ['  cd sul ', 'CD-SUL'],
]);

it('rejects invalid codes', function (string $code) {
    expect(fn () => Warehouse::factory()->create(['code' => $code]))->toThrow(InvalidArgumentException::class);
})->with([
    'empty' => [''],
    'too long' => ['CODIGO-MUITO-LONGO'],
    'symbols' => ['LOJA#1'],
]);

it('keeps codes unique per company only', function () {
    $tenant = Tenant::factory()->create();
    Warehouse::factory()->for($tenant)->create(['code' => 'MATRIZ']);

    expect(Warehouse::factory()->create(['code' => 'MATRIZ'])->code)->toBe('MATRIZ')
        ->and(fn () => Warehouse::factory()->for($tenant)->create(['code' => 'matriz']))
        ->toThrow(UniqueConstraintViolationException::class);
});

it('casts the state and labels the warehouse', function () {
    $warehouse = Warehouse::factory()->create(['code' => 'CD-SUL', 'name' => 'Centro de distribuição', 'state' => 'PR']);

    expect($warehouse->fresh()?->state)->toBe(BrazilianState::PR)
        ->and($warehouse->label())->toBe('CD-SUL — Centro de distribuição');
});

it('never takes the tenant from input nor lets it change', function () {
    $warehouse = Warehouse::factory()->create();

    expect(fn () => new Warehouse(['tenant_id' => 1]))->toThrow(MassAssignmentException::class)
        ->and(fn () => $warehouse->forceFill(['tenant_id' => Tenant::factory()->create()->id])->save())
        ->toThrow(TenancyViolation::class);
});
