<?php

namespace App\Actions\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Inventory\StockLedger;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Purchasing\Exceptions\InvalidPurchaseOrder;
use App\Purchasing\Exceptions\InvalidPurchaseOrderTransition;
use App\Purchasing\Exceptions\OverReceipt;
use App\Tenancy\TenantScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Registers a delivery (complete or partial) against a submitted order.
 *
 * One transaction: lock the order, check the status and that no line goes above
 * what was ordered, record a stock receipt per line through StockLedger, update
 * the received quantities and move the order to partially received or received.
 * Any failure rolls the whole delivery back.
 *
 * Idempotent: the caller sends a UUID per delivery (the form generates one when it
 * opens). Repeating the call with the same key — a double click, a retried request —
 * returns the receipt already recorded and touches nothing.
 */
final class ReceivePurchaseOrder
{
    use LocksPurchaseOrders;

    public function __construct(private readonly StockLedger $ledger) {}

    /**
     * @param  array<int, int>  $quantities  quantity received keyed by purchase order item id; zeros are skipped
     */
    public function handle(PurchaseOrder $order, array $quantities, string $idempotencyKey, ?User $user = null): PurchaseReceipt
    {
        if (! Str::isUuid($idempotencyKey)) {
            throw InvalidPurchaseOrder::invalidReceiptKey();
        }

        foreach ($quantities as $quantity) {
            if ($quantity < 0) {
                throw InvalidPurchaseOrder::quantityMustBePositive($quantity);
            }
        }

        $quantities = array_filter($quantities, fn (int $quantity): bool => $quantity > 0);

        if ($quantities === []) {
            throw InvalidPurchaseOrder::nothingToReceive();
        }

        $receipt = DB::transaction(function () use ($order, $quantities, $idempotencyKey, $user): PurchaseReceipt {
            $locked = $this->lockOrder($order);

            $existing = PurchaseReceipt::withoutTenancy()
                ->where('purchase_order_id', $locked->id)
                ->where('idempotency_key', $idempotencyKey)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            if (! $locked->status->canReceive()) {
                throw InvalidPurchaseOrderTransition::cannotReceive($locked->status);
            }

            $items = $this->items($locked);

            foreach ($quantities as $itemId => $quantity) {
                $item = $items[$itemId] ?? throw InvalidPurchaseOrder::unknownLine($itemId);

                if ($quantity > $item->pendingQuantity()) {
                    throw OverReceipt::for($item, $quantity);
                }
            }

            $receipt = new PurchaseReceipt;
            $receipt->forceFill([
                'tenant_id' => $locked->tenant_id,
                'purchase_order_id' => $locked->id,
                'user_id' => $user?->id,
                'idempotency_key' => $idempotencyKey,
            ])->save();

            $warehouse = Warehouse::withoutTenancy()->where('tenant_id', $locked->tenant_id)->findOrFail($locked->warehouse_id);
            $reason = "Recebimento do pedido {$locked->code()}";

            // Stock levels are locked line by line; a fixed order (product id) keeps two
            // receipts with the same products from waiting on each other.
            uasort($items, fn (PurchaseOrderItem $a, PurchaseOrderItem $b): int => $a->product_id <=> $b->product_id);

            foreach ($items as $item) {
                $quantity = $quantities[$item->id] ?? 0;

                if ($quantity === 0) {
                    continue;
                }

                $movement = $this->ledger->receive($item->product, $warehouse, $quantity, $reason, $user);

                $item->forceFill(['received_quantity' => $item->received_quantity + $quantity])->save();

                (new PurchaseReceiptItem)->forceFill([
                    'purchase_receipt_id' => $receipt->id,
                    'purchase_order_item_id' => $item->id,
                    'stock_movement_id' => $movement->id,
                    'quantity' => $quantity,
                ])->save();
            }

            $complete = collect($items)->every(fn (PurchaseOrderItem $item): bool => $item->isFullyReceived());
            $next = $complete ? PurchaseOrderStatus::Received : PurchaseOrderStatus::PartiallyReceived;

            if ($next !== $locked->status) {
                $locked->transitionTo($next);
                $locked->save();
            }

            return $receipt;
        });

        $order->refresh();

        return $receipt;
    }

    /**
     * Lines of the order with their products (trashed ones included), keyed by line id.
     *
     * @return array<int, PurchaseOrderItem>
     */
    private function items(PurchaseOrder $order): array
    {
        $items = PurchaseOrderItem::withoutTenancy()
            ->where('tenant_id', $order->tenant_id)
            ->where('purchase_order_id', $order->id)
            ->get();

        $products = Product::withTrashed()
            ->withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $order->tenant_id)
            ->whereIn('id', $items->pluck('product_id')->all())
            ->get()
            ->keyBy('id');

        $keyed = [];

        foreach ($items as $item) {
            $item->setRelation('product', $products->get($item->product_id));
            $keyed[$item->id] = $item;
        }

        return $keyed;
    }
}
