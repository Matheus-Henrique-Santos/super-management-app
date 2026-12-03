<?php

use App\Enums\ProductUnit;

it('offers every unit with a readable label', function () {
    expect(ProductUnit::options())
        ->toHaveCount(count(ProductUnit::cases()))
        ->toHaveKey('un', 'Unidade (un)')
        ->toHaveKey('kg', 'Quilograma (kg)')
        ->toHaveKey('cx', 'Caixa (cx)');
});

it('stores short codes that fit the column', function () {
    foreach (ProductUnit::cases() as $unit) {
        expect(strlen($unit->value))->toBeLessThanOrEqual(3);
    }
});
