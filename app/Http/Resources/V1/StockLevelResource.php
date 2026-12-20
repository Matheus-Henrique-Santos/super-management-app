<?php

namespace App\Http\Resources\V1;

use App\Models\StockLevel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin StockLevel
 */
class StockLevelResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'product' => [
                'id' => $this->product->id,
                'sku' => $this->product->sku,
                'name' => $this->product->name,
                'min_stock' => $this->product->min_stock,
            ],
            'warehouse' => [
                'id' => $this->warehouse->id,
                'code' => $this->warehouse->code,
            ],
            'quantity' => $this->quantity,
            'below_minimum' => $this->quantity < $this->product->min_stock,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
