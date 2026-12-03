<?php

namespace App\Purchasing\Replenishment;

use App\Models\Product;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Support\Money;

/**
 * "Order N units of this product for this warehouse, preferably from this supplier."
 *
 * `quantity` refills the warehouse up to the product's maximum (or its minimum when
 * there is no maximum), counting what is already on its way in open purchase orders.
 */
final readonly class ReorderSuggestion
{
    public function __construct(
        public Product $product,
        public Warehouse $warehouse,
        public int $balance,
        public int $incoming,
        public int $quantity,
        public ?Supplier $supplier,
        public ?Money $unitCost,
        public ?int $leadTimeDays,
    ) {}

    public function target(): int
    {
        return $this->product->max_stock ?? $this->product->min_stock;
    }

    public function shortage(): int
    {
        return max(0, $this->product->min_stock - $this->balance - $this->incoming);
    }

    public function total(): ?Money
    {
        return $this->unitCost?->multiply($this->quantity);
    }

    /** Suggestions sharing this key become one purchase order. */
    public function orderKey(): string
    {
        return $this->warehouse->id.':'.($this->supplier->id ?? 0);
    }
}
