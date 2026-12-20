<?php

namespace App\Panel;

use App\Enums\PurchaseOrderStatus;
use App\Support\LocalTime;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Computes the company panel in three aggregate queries, whatever the size of the
 * catalog: one for the stock value, one for the items below minimum and one for
 * the purchase orders in progress. Every query filters by the given tenant explicitly.
 */
final class DashboardMetrics
{
    public function for(int $tenantId, ?Carbon $today = null): DashboardSnapshot
    {
        $stock = $this->stock($tenantId);
        $shortages = $this->shortages($tenantId);
        $orders = $this->ordersInProgress($tenantId, ($today ?? LocalTime::today())->toDateString());

        return new DashboardSnapshot(
            stockValue: Money::fromCents((int) $stock->value_cents),
            stockUnits: (int) $stock->units,
            unpricedProducts: (int) $stock->unpriced,
            belowMinimum: (int) $shortages->below_minimum,
            outOfStock: (int) $shortages->out_of_stock,
            openOrders: (int) $orders->open_orders,
            openOrdersValue: Money::fromCents((int) $orders->value_cents),
            overdueOrders: (int) $orders->overdue,
            draftOrders: (int) $orders->drafts,
        );
    }

    /**
     * Stock is valued at the cheapest cost among the product's active suppliers,
     * the same reference the replenishment planner uses to suggest orders.
     */
    private function stock(int $tenantId): object
    {
        $costs = DB::table('product_supplier as ps')
            ->join('suppliers as s', 's.id', '=', 'ps.supplier_id')
            ->where('s.tenant_id', $tenantId)
            ->whereNull('s.deleted_at')
            ->groupBy('ps.product_id')
            ->select('ps.product_id')
            ->selectRaw('MIN(ps.cost_cents) AS unit_cost');

        return DB::table('stock_levels as l')
            ->leftJoinSub($costs, 'c', 'c.product_id', '=', 'l.product_id')
            ->where('l.tenant_id', $tenantId)
            ->where('l.quantity', '>', 0)
            ->selectRaw('COALESCE(SUM(l.quantity * c.unit_cost), 0) AS value_cents')
            ->selectRaw('COALESCE(SUM(l.quantity), 0) AS units')
            ->selectRaw('COUNT(DISTINCT CASE WHEN c.unit_cost IS NULL THEN l.product_id END) AS unpriced')
            ->first() ?? (object) ['value_cents' => 0, 'units' => 0, 'unpriced' => 0];
    }

    /**
     * Every active product with a minimum, in every warehouse (a missing balance row is zero).
     */
    private function shortages(int $tenantId): object
    {
        return DB::table('products as p')
            ->crossJoin('warehouses as w')
            ->leftJoin('stock_levels as l', function ($join): void {
                $join->on('l.product_id', '=', 'p.id')->on('l.warehouse_id', '=', 'w.id');
            })
            ->where('p.tenant_id', $tenantId)
            ->where('w.tenant_id', $tenantId)
            ->whereNull('p.deleted_at')
            ->where('p.min_stock', '>', 0)
            ->whereRaw('COALESCE(l.quantity, 0) < p.min_stock')
            ->selectRaw('COUNT(*) AS below_minimum')
            ->selectRaw('COALESCE(SUM(CASE WHEN COALESCE(l.quantity, 0) = 0 THEN 1 ELSE 0 END), 0) AS out_of_stock')
            ->first() ?? (object) ['below_minimum' => 0, 'out_of_stock' => 0];
    }

    /**
     * Orders waiting for goods, plus how many drafts are waiting to be sent.
     */
    private function ordersInProgress(int $tenantId, string $today): object
    {
        $draft = PurchaseOrderStatus::Draft->value;
        $inProgress = [$draft, PurchaseOrderStatus::Submitted->value, PurchaseOrderStatus::PartiallyReceived->value];

        return DB::table('purchase_orders as o')
            ->leftJoin('purchase_order_items as i', 'i.purchase_order_id', '=', 'o.id')
            ->where('o.tenant_id', $tenantId)
            ->whereIn('o.status', $inProgress)
            ->selectRaw('COUNT(DISTINCT CASE WHEN o.status <> ? THEN o.id END) AS open_orders', [$draft])
            ->selectRaw('COALESCE(SUM(CASE WHEN o.status <> ? THEN (i.quantity - i.received_quantity) * i.unit_cost_cents ELSE 0 END), 0) AS value_cents', [$draft])
            ->selectRaw('COUNT(DISTINCT CASE WHEN o.status <> ? AND o.expected_on < ? THEN o.id END) AS overdue', [$draft, $today])
            ->selectRaw('COUNT(DISTINCT CASE WHEN o.status = ? THEN o.id END) AS drafts', [$draft])
            ->first() ?? (object) ['open_orders' => 0, 'value_cents' => 0, 'overdue' => 0, 'drafts' => 0];
    }
}
