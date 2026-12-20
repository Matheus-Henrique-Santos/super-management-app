<?php

namespace App\Actions\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Support\LocalTime;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sends a draft to the supplier: from here on the lines are fixed and goods can be received.
 *
 * An order without a delivery forecast gets one from the lead times registered with
 * the supplier, counted from the day it is sent. Without a date it could never be late.
 */
final class SubmitPurchaseOrder
{
    use LocksPurchaseOrders;

    public function handle(PurchaseOrder $order): PurchaseOrder
    {
        DB::transaction(function () use ($order): void {
            $locked = $this->lockOrder($order);
            $locked->transitionTo(PurchaseOrderStatus::Submitted);
            $locked->expected_on ??= $this->forecast($locked);
            $locked->save();
        });

        return $order->refresh();
    }

    /** The day the slowest item should arrive, or null when no lead time is registered. */
    private function forecast(PurchaseOrder $order): ?Carbon
    {
        $leadTime = DB::table('product_supplier')
            ->where('supplier_id', $order->supplier_id)
            ->whereIn('product_id', DB::table('purchase_order_items')->where('purchase_order_id', $order->id)->select('product_id'))
            ->max('lead_time_days');

        return $leadTime !== null ? LocalTime::today()->addDays((int) $leadTime) : null;
    }
}
