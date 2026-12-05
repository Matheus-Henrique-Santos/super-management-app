<?php

namespace App\Http\Resources\V1;

use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An order with its lines. Expects supplier, warehouse and items.product loaded.
 *
 * @mixin PurchaseOrder
 */
class PurchaseOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code(),
            'number' => $this->number,
            'status' => ['code' => $this->status->value, 'label' => $this->status->label()],
            'supplier' => ['id' => $this->supplier->id, 'name' => $this->supplier->displayName()],
            'warehouse' => ['id' => $this->warehouse->id, 'code' => $this->warehouse->code],
            'expected_on' => $this->expected_on?->toDateString(),
            'notes' => $this->notes,
            'total' => $this->total(),
            'items' => $this->items->map(fn (PurchaseOrderItem $item): array => [
                'id' => $item->id,
                'product' => ['id' => $item->product->id, 'sku' => $item->product->sku, 'name' => $item->product->name],
                'quantity' => $item->quantity,
                'received_quantity' => $item->received_quantity,
                'unit_cost' => $item->unitCost(),
                'total' => $item->total(),
            ])->all(),
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'received_at' => $this->received_at?->toIso8601String(),
            'cancelled_at' => $this->cancelled_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
