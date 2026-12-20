<?php

use App\Catalog\Import\ProductRow;
use App\Catalog\Import\ProductRowValidator;
use App\Enums\ProductUnit;

function productCsvRow(array $overrides = []): array
{
    return array_merge([
        'sku' => ' cx 40 ', 'nome' => ' Caixa 40x30 ', 'unidade' => 'CX',
        'preco' => '1.234,56', 'estoque_minimo' => '10', 'estoque_maximo' => '50',
    ], $overrides);
}

it('normalizes a valid row', function () {
    $row = (new ProductRowValidator)->validate(productCsvRow());

    expect($row)->toEqual(new ProductRow('CX-40', 'Caixa 40x30', ProductUnit::Box, 123456, 10, 50));
});

it('treats a blank minimum as zero and a blank maximum as no maximum', function () {
    $row = (new ProductRowValidator)->validate(productCsvRow(['estoque_minimo' => '', 'estoque_maximo' => '']));

    expect($row)->toBeInstanceOf(ProductRow::class)
        ->minStock->toBe(0)
        ->maxStock->toBeNull();
});

it('reports every invalid column by its CSV name', function () {
    $errors = (new ProductRowValidator)->validate([
        'sku' => 'ç#', 'nome' => '', 'unidade' => 'pacote', 'preco' => '-3', 'estoque_minimo' => '1,5', 'estoque_maximo' => 'x',
    ]);

    expect($errors)->toBeArray()->toHaveKeys(['sku', 'nome', 'unidade', 'preco', 'estoque_minimo', 'estoque_maximo'])
        ->and($errors['unidade'])->toContain('un, kg, g, cx, m, l');
});

it('rejects a price above the limit of one unit', function () {
    expect((new ProductRowValidator)->validate(productCsvRow(['preco' => '7891234567895'])))
        ->toBe(['preco' => 'O preço pode ser de no máximo R$ 10.000.000,00.']);
});

it('rejects a maximum below the minimum', function () {
    $errors = (new ProductRowValidator)->validate(productCsvRow(['estoque_minimo' => '20', 'estoque_maximo' => '5']));

    expect($errors)->toBe(['estoque_maximo' => 'Estoque máximo não pode ser menor que o mínimo.']);
});

it('rejects quantities above the catalog limit', function () {
    $errors = (new ProductRowValidator)->validate(productCsvRow(['estoque_minimo' => '1000001', 'estoque_maximo' => '']));

    expect($errors)->toHaveKey('estoque_minimo');
});
