<?php

namespace App\Actions\Catalog;

use App\Models\Product;
use App\Models\Supplier;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the purchasing terms (cost, lead time, supplier SKU) of a product.
 *
 * The pivot has no tenant_id of its own, so this is the gate that keeps a product
 * from being linked to another company's supplier: every id must be visible through
 * the tenant scope *and* belong to the product's tenant. Links to trashed suppliers
 * are left alone, so restoring a supplier brings its terms back.
 */
final class SyncProductSuppliers
{
    /**
     * @param  array<int, array{cost: Money, lead_time_days: int, supplier_sku?: string|null}>  $terms  keyed by supplier id
     */
    public function handle(Product $product, array $terms): void
    {
        $ids = array_map('intval', array_keys($terms));

        $available = Supplier::query()
            ->where('tenant_id', $product->tenant_id)
            ->whereKey($ids)
            ->pluck('id')
            ->all();

        $missing = array_values(array_diff($ids, $available));

        if ($missing !== []) {
            throw SupplierUnavailable::forIds($missing);
        }

        DB::transaction(function () use ($product, $terms, $ids): void {
            $activeLinked = $product->suppliers()->pluck('suppliers.id')->all();
            $removed = array_values(array_diff($activeLinked, $ids));

            if ($removed !== []) {
                $product->suppliers()->detach($removed);
            }

            foreach ($terms as $supplierId => $term) {
                $product->suppliers()->syncWithoutDetaching([$supplierId => [
                    'cost_cents' => $term['cost']->cents,
                    'lead_time_days' => $term['lead_time_days'],
                    'supplier_sku' => $term['supplier_sku'] ?? null,
                ]]);
            }
        });
    }
}
