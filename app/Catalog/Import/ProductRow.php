<?php

namespace App\Catalog\Import;

use App\Enums\ProductUnit;

/**
 * A CSV line that passed validation, already normalized (SKU upper case, price in cents).
 */
final readonly class ProductRow
{
    public function __construct(
        public string $sku,
        public string $name,
        public ProductUnit $unit,
        public int $priceCents,
        public int $minStock,
        public ?int $maxStock,
    ) {}

    /**
     * Only the columns the CSV carries; description, dimensions and supplier terms
     * of an existing product are left as they are.
     *
     * @return array{name: string, unit: ProductUnit, price_cents: int, min_stock: int, max_stock: int|null}
     */
    public function attributes(): array
    {
        return [
            'name' => $this->name,
            'unit' => $this->unit,
            'price_cents' => $this->priceCents,
            'min_stock' => $this->minStock,
            'max_stock' => $this->maxStock,
        ];
    }
}
