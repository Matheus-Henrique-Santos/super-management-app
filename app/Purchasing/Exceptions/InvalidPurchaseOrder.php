<?php

namespace App\Purchasing\Exceptions;

use App\Models\Product;
use InvalidArgumentException;

/**
 * Input a purchase order cannot be built or received from, whatever its status:
 * records from another company, empty orders, unknown lines. Forms validate these
 * first; reaching here from the UI is a bug or tampering.
 */
final class InvalidPurchaseOrder extends InvalidArgumentException
{
    public static function tenantMismatch(): self
    {
        return new self('Supplier, warehouse and products must belong to the same company.');
    }

    public static function supplierUnavailable(): self
    {
        return new self('The supplier is in the trash and cannot receive new orders.');
    }

    public static function productUnavailable(Product $product): self
    {
        return new self("Product [{$product->sku}] is in the trash and cannot be ordered.");
    }

    public static function noLines(): self
    {
        return new self('A purchase order needs at least one line.');
    }

    public static function duplicateProduct(Product $product): self
    {
        return new self("Product [{$product->sku}] appears more than once; use a single line with the total quantity.");
    }

    public static function quantityMustBePositive(int $quantity): self
    {
        return new self("Quantity must be a positive whole number, got {$quantity}.");
    }

    public static function missingCost(Product $product): self
    {
        return new self("No unit cost given for [{$product->sku}] and the supplier has no cost registered for it.");
    }

    public static function nothingToReceive(): self
    {
        return new self('A receipt needs at least one line with a positive quantity.');
    }

    public static function unknownLine(int $itemId): self
    {
        return new self("Line [{$itemId}] does not belong to this purchase order.");
    }

    public static function invalidReceiptKey(): self
    {
        return new self('A receipt needs a UUID idempotency key.');
    }
}
