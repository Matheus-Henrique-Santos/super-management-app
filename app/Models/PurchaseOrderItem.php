<?php

namespace App\Models;

use App\Support\Money;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One product on a purchase order: how much was ordered, at what cost, and how
 * much has arrived so far. `received_quantity` only grows, through ReceivePurchaseOrder.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $purchase_order_id
 * @property int $product_id
 * @property int $quantity
 * @property int $unit_cost_cents
 * @property int $received_quantity
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read PurchaseOrder $purchaseOrder
 * @property-read Product $product
 */
class PurchaseOrderItem extends Model
{
    use BelongsToTenant;

    /** Lines are written by the purchasing actions with explicit attributes. */
    protected $guarded = ['*'];

    protected $attributes = [
        'received_quantity' => 0,
    ];

    public function unitCost(): Money
    {
        return Money::fromCents($this->unit_cost_cents);
    }

    public function total(): Money
    {
        return $this->unitCost()->multiply($this->quantity);
    }

    public function pendingQuantity(): int
    {
        return max(0, $this->quantity - $this->received_quantity);
    }

    public function isFullyReceived(): bool
    {
        return $this->received_quantity >= $this->quantity;
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * Products may be trashed after being ordered; the order still shows and receives them.
     *
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'unit_cost_cents' => 'integer',
            'received_quantity' => 'integer',
        ];
    }
}
