<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Quantity of one order line covered by a receipt, linked to the stock movement it
 * produced. No tenant_id of its own: it is only reached through its receipt.
 *
 * @property int $id
 * @property int $purchase_receipt_id
 * @property int $purchase_order_item_id
 * @property int $stock_movement_id
 * @property int $quantity
 * @property-read PurchaseReceipt $receipt
 * @property-read PurchaseOrderItem $orderItem
 * @property-read StockMovement $stockMovement
 */
class PurchaseReceiptItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['*'];

    /**
     * @return BelongsTo<PurchaseReceipt, $this>
     */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(PurchaseReceipt::class, 'purchase_receipt_id');
    }

    /**
     * @return BelongsTo<PurchaseOrderItem, $this>
     */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderItem::class, 'purchase_order_item_id');
    }

    /**
     * @return BelongsTo<StockMovement, $this>
     */
    public function stockMovement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }
}
