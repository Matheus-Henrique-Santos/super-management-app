<?php

namespace App\Inventory\Exceptions;

use InvalidArgumentException;

/**
 * A movement request that makes no sense regardless of the balance: zero or negative
 * quantities, a transfer to the same warehouse, records from different companies.
 * Forms validate these first; reaching here is a bug or tampering.
 */
final class InvalidStockMovement extends InvalidArgumentException
{
    public static function quantityMustBePositive(int $quantity): self
    {
        return new self("Quantity must be a positive whole number, got {$quantity}.");
    }

    public static function countCannotBeNegative(int $counted): self
    {
        return new self("A counted quantity cannot be negative, got {$counted}.");
    }

    public static function sameWarehouse(): self
    {
        return new self('A transfer needs two different warehouses.');
    }

    public static function tenantMismatch(): self
    {
        return new self('Product and warehouses must belong to the same company.');
    }

    public static function reasonRequired(): self
    {
        return new self('An adjustment needs a reason.');
    }
}
