<?php

namespace App\Actions\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use Illuminate\Support\Facades\DB;

/**
 * Sends a draft to the supplier: from here on the lines are fixed and goods can be received.
 */
final class SubmitPurchaseOrder
{
    use LocksPurchaseOrders;

    public function handle(PurchaseOrder $order): PurchaseOrder
    {
        DB::transaction(function () use ($order): void {
            $locked = $this->lockOrder($order);
            $locked->transitionTo(PurchaseOrderStatus::Submitted);
            $locked->save();
        });

        return $order->refresh();
    }
}
