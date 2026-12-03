<?php

namespace App\Inventory\Exceptions;

use App\Models\Product;
use App\Models\Warehouse;
use DomainException;

/**
 * A movement would leave a negative balance. Raised inside the locked transaction,
 * so the check sees the balance every concurrent movement has already committed.
 */
final class InsufficientStock extends DomainException
{
    public function __construct(
        public readonly int $productId,
        public readonly int $warehouseId,
        public readonly int $available,
        public readonly int $requested,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function for(Product $product, Warehouse $warehouse, int $available, int $requested): self
    {
        return new self(
            $product->id,
            $warehouse->id,
            $available,
            $requested,
            "Saldo insuficiente de {$product->name} em {$warehouse->code}: disponível {$available}, solicitado {$requested}.",
        );
    }
}
