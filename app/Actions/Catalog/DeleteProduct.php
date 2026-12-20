<?php

namespace App\Actions\Catalog;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockLevel;
use App\Purchasing\Replenishment\ReorderPlanner;
use Illuminate\Support\Facades\DB;

/**
 * Moves a product to the trash, unless it still has stock or is expected in an order.
 */
final class DeleteProduct
{
    public function handle(Product $product): void
    {
        DB::transaction(function () use ($product): void {
            // Locked like the ledger does, so a movement in progress is seen here.
            $warehouses = StockLevel::query()
                ->where('product_id', $product->id)
                ->where('quantity', '>', 0)
                ->with('warehouse')
                ->lockForUpdate()
                ->get()
                ->map(fn (StockLevel $level): string => $level->warehouse->code)
                ->sort()
                ->values()
                ->all();

            if ($warehouses !== []) {
                throw ProductInUse::inStock($product->sku, $warehouses);
            }

            $orders = PurchaseOrder::query()
                ->whereIn('status', ReorderPlanner::COVERING_STATUSES)
                ->whereHas('items', fn ($items) => $items
                    ->where('product_id', $product->id)
                    ->whereColumn('received_quantity', '<', 'quantity'))
                ->orderBy('number')
                ->get()
                ->map(fn (PurchaseOrder $order): string => $order->code())
                ->values()
                ->all();

            if ($orders !== []) {
                throw ProductInUse::onOrder($product->sku, $orders);
            }

            $product->delete();
        });
    }
}
