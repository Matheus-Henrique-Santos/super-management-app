<?php

namespace App\Purchasing\Exceptions;

use App\Models\Supplier;
use App\Models\Warehouse;
use RuntimeException;

/**
 * The suggestions a draft would be built from are gone: someone already generated
 * that draft, stock arrived, or the minimums changed since the screen was loaded.
 */
final class NothingToReorder extends RuntimeException
{
    public static function for(Warehouse $warehouse, Supplier $supplier): self
    {
        return new self("Nothing left to reorder from [{$supplier->displayName()}] for warehouse [{$warehouse->code}].");
    }
}
