<?php

namespace App\Inventory\Exceptions;

use LogicException;

/**
 * Code tried to rewrite stock history. Corrections are new movements (adjustments).
 */
final class ImmutableStockMovement extends LogicException
{
    public static function cannot(string $operation): self
    {
        return new self("Stock movements are append-only and cannot be {$operation}d. Record an adjustment instead.");
    }
}
