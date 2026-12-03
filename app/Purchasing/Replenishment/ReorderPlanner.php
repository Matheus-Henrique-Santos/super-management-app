<?php

namespace App\Purchasing\Replenishment;

use App\Enums\PurchaseOrderStatus;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Finds what each warehouse must reorder.
 *
 * A product needs reordering in a warehouse when its balance plus what is still
 * pending in open purchase orders for that warehouse (drafts included, so a draft
 * already generated is not suggested again) is below the product's minimum.
 * The suggestion refills up to the maximum, or to the minimum when there is none.
 *
 * Each suggestion picks the cheapest active supplier registered for the product
 * (ties: shorter lead time, then the oldest supplier). Products without a supplier
 * are still suggested, so nobody misses the shortage, but cannot become an order.
 *
 * The tenant is explicit instead of coming from the request: the scheduled command
 * runs it for every company with nobody logged in.
 */
final class ReorderPlanner
{
    /** Orders whose pending quantities already cover a shortage. */
    public const COVERING_STATUSES = [
        PurchaseOrderStatus::Draft,
        PurchaseOrderStatus::Submitted,
        PurchaseOrderStatus::PartiallyReceived,
    ];

    /**
     * @return Collection<int, ReorderSuggestion> ordered by warehouse code, then SKU
     */
    public function suggest(Tenant $tenant, ?Warehouse $warehouse = null): Collection
    {
        $rows = $this->shortages($tenant->id, $warehouse?->id);

        if ($rows->isEmpty()) {
            return collect();
        }

        $productIds = $rows->pluck('product_id')->unique()->all();

        $products = Product::withoutTenancy()->where('tenant_id', $tenant->id)->whereKey($productIds)->get()->keyBy('id');
        $warehouses = Warehouse::withoutTenancy()->where('tenant_id', $tenant->id)
            ->whereKey($rows->pluck('warehouse_id')->unique()->all())->get()->keyBy('id');
        $offers = $this->cheapestOffers($tenant->id, $productIds);

        return $rows->map(function (stdClass $row) use ($products, $warehouses, $offers): ReorderSuggestion {
            /** @var Product $product */
            $product = $products->get($row->product_id);
            $balance = (int) $row->balance;
            $incoming = (int) $row->incoming;
            $target = $product->max_stock ?? $product->min_stock;
            $offer = $offers[$product->id] ?? null;

            return new ReorderSuggestion(
                product: $product,
                warehouse: $warehouses->get($row->warehouse_id),
                balance: $balance,
                incoming: $incoming,
                quantity: $target - $balance - $incoming,
                supplier: $offer['supplier'] ?? null,
                unitCost: isset($offer['cost_cents']) ? Money::fromCents($offer['cost_cents']) : null,
                leadTimeDays: $offer['lead_time_days'] ?? null,
            );
        })->values();
    }

    /**
     * One row per (product, warehouse) below the minimum. Warehouses without a
     * stock_levels row for the product count as zero.
     *
     * @return Collection<int, stdClass> product_id, warehouse_id, balance, incoming
     */
    private function shortages(int $tenantId, ?int $warehouseId): Collection
    {
        $incoming = DB::table('purchase_order_items as i')
            ->join('purchase_orders as o', 'o.id', '=', 'i.purchase_order_id')
            ->where('o.tenant_id', $tenantId)
            ->whereIn('o.status', array_map(fn (PurchaseOrderStatus $status): string => $status->value, self::COVERING_STATUSES))
            ->groupBy('i.product_id', 'o.warehouse_id')
            ->select('i.product_id', 'o.warehouse_id')
            ->selectRaw('SUM(i.quantity - i.received_quantity) AS quantity');

        return DB::table('products as p')
            ->crossJoin('warehouses as w')
            ->leftJoin('stock_levels as l', function ($join): void {
                $join->on('l.product_id', '=', 'p.id')->on('l.warehouse_id', '=', 'w.id');
            })
            ->leftJoinSub($incoming, 'inc', function ($join): void {
                $join->on('inc.product_id', '=', 'p.id')->on('inc.warehouse_id', '=', 'w.id');
            })
            ->where('p.tenant_id', $tenantId)
            ->where('w.tenant_id', $tenantId)
            ->when($warehouseId !== null, fn ($query) => $query->where('w.id', $warehouseId))
            ->whereNull('p.deleted_at')
            ->where('p.min_stock', '>', 0)
            ->whereRaw('COALESCE(l.quantity, 0) + COALESCE(inc.quantity, 0) < p.min_stock')
            ->orderBy('w.code')
            ->orderBy('p.sku')
            ->select('p.id as product_id', 'w.id as warehouse_id')
            ->selectRaw('COALESCE(l.quantity, 0) AS balance')
            ->selectRaw('COALESCE(inc.quantity, 0) AS incoming')
            ->get();
    }

    /**
     * @param  array<int, int>  $productIds
     * @return array<int, array{supplier: Supplier, cost_cents: int, lead_time_days: int}>
     */
    private function cheapestOffers(int $tenantId, array $productIds): array
    {
        $terms = DB::table('product_supplier as ps')
            ->join('suppliers as s', 's.id', '=', 'ps.supplier_id')
            ->where('s.tenant_id', $tenantId)
            ->whereNull('s.deleted_at')
            ->whereIn('ps.product_id', $productIds)
            ->orderBy('ps.cost_cents')
            ->orderBy('ps.lead_time_days')
            ->orderBy('s.id')
            ->get(['ps.product_id', 'ps.supplier_id', 'ps.cost_cents', 'ps.lead_time_days']);

        $suppliers = Supplier::withoutTenancy()->where('tenant_id', $tenantId)
            ->whereKey($terms->pluck('supplier_id')->unique()->all())->get()->keyBy('id');

        $offers = [];

        foreach ($terms as $term) {
            $offers[(int) $term->product_id] ??= [
                'supplier' => $suppliers->get($term->supplier_id),
                'cost_cents' => (int) $term->cost_cents,
                'lead_time_days' => (int) $term->lead_time_days,
            ];
        }

        return $offers;
    }
}
