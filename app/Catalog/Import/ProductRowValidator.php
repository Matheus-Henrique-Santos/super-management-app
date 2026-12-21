<?php

namespace App\Catalog\Import;

use App\Enums\ProductUnit;
use App\Models\Product;
use App\Support\Money;

/**
 * Validates one CSV line with the same rules as the product form, with messages
 * that name the CSV column so the report tells the user exactly what to fix.
 */
final class ProductRowValidator
{
    /**
     * @param  array<string, string>  $row
     * @return ProductRow|array<string, string> the normalized row, or column => message
     */
    public function validate(array $row): ProductRow|array
    {
        $errors = [];

        $sku = Product::normalizeSku($row['sku'] ?? '');

        if ($sku === '') {
            $errors['sku'] = 'Informe o SKU.';
        } elseif (preg_match(Product::SKU_PATTERN, $sku) !== 1) {
            $errors['sku'] = 'SKU inválido: use até 40 letras, números, ponto, hífen ou sublinhado.';
        }

        $name = trim($row['nome'] ?? '');

        if ($name === '') {
            $errors['nome'] = 'Informe o nome do produto.';
        } elseif (mb_strlen($name) > 150) {
            $errors['nome'] = 'O nome deve ter no máximo 150 caracteres.';
        }

        $unit = ProductUnit::tryFrom(mb_strtolower(trim($row['unidade'] ?? '')));

        if ($unit === null) {
            $errors['unidade'] = 'Unidade inválida; use '.implode(', ', array_column(ProductUnit::cases(), 'value')).'.';
        }

        $price = Money::tryParse($row['preco'] ?? '');

        if ($price === null) {
            $errors['preco'] = 'Preço inválido; use o formato 12,50 ou 1.234,56.';
        } elseif ($price->cents > Money::MAX_UNIT_CENTS) {
            $errors['preco'] = 'O preço pode ser de no máximo '.Money::fromCents(Money::MAX_UNIT_CENTS)->format().'.';
        }

        $minInput = trim($row['estoque_minimo'] ?? '');
        $minStock = $minInput === '' ? 0 : self::quantity($minInput);

        if ($minStock === null) {
            $errors['estoque_minimo'] = 'Estoque mínimo deve ser um número inteiro entre 0 e '.Product::MAX_QUANTITY.'.';
        }

        $maxInput = trim($row['estoque_maximo'] ?? '');
        $maxStock = $maxInput === '' ? null : self::quantity($maxInput);

        if ($maxInput !== '' && $maxStock === null) {
            $errors['estoque_maximo'] = 'Estoque máximo deve ser um número inteiro entre 0 e '.Product::MAX_QUANTITY.'.';
        } elseif ($maxStock !== null && $minStock !== null && $maxStock < $minStock) {
            $errors['estoque_maximo'] = 'Estoque máximo não pode ser menor que o mínimo.';
        }

        if ($errors !== [] || $unit === null || $price === null || $minStock === null) {
            return $errors;
        }

        return new ProductRow($sku, $name, $unit, $price->cents, $minStock, $maxStock);
    }

    private static function quantity(string $value): ?int
    {
        if (preg_match('/^\d{1,7}$/', $value) !== 1) {
            return null;
        }

        $quantity = (int) $value;

        return $quantity <= Product::MAX_QUANTITY ? $quantity : null;
    }
}
