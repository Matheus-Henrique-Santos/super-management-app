<?php

namespace App\Actions\Purchasing;

use App\Models\PurchaseOrder;

/**
 * Every change to a purchase order starts by locking its row (SELECT ... FOR UPDATE),
 * so submit, cancel and receipts on the same order run one after the other and each
 * one sees the status the previous one committed.
 *
 * Queries go around the tenant scope on purpose: the order instance was already
 * resolved under it, and the actions must also work from jobs and commands.
 */
trait LocksPurchaseOrders
{
    private function lockOrder(PurchaseOrder $order): PurchaseOrder
    {
        return PurchaseOrder::withoutTenancy()
            ->where('tenant_id', $order->tenant_id)
            ->whereKey($order->id)
            ->lockForUpdate()
            ->firstOrFail();
    }
}
