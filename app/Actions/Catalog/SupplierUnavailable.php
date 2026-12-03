<?php

namespace App\Actions\Catalog;

use InvalidArgumentException;

/**
 * A product was linked to a supplier the company cannot see: another tenant's,
 * trashed or nonexistent. Forms validate this first; reaching here is a bug or tampering.
 */
final class SupplierUnavailable extends InvalidArgumentException
{
    /**
     * @param  list<int>  $supplierIds
     */
    public static function forIds(array $supplierIds): self
    {
        return new self('Suppliers not available to this company: '.implode(', ', $supplierIds).'.');
    }
}
