<?php

namespace App\Actions\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use Illuminate\Support\Facades\DB;

/**
 * Gives up on an order that has not arrived in full. Goods already received stay
 * in stock: the ledger is append-only, and returning them is a separate movement.
 */
final class CancelPurchaseOrder
{
    use LocksPurchaseOrders;

    public function handle(PurchaseOrder $order): PurchaseOrder
    {
        DB::transaction(function () use ($order): void {
            $locked = $this->lockOrder($order);
            $locked->transitionTo(PurchaseOrderStatus::Cancelled);
            $locked->save();
        });

        return $order->refresh();
    }
}
