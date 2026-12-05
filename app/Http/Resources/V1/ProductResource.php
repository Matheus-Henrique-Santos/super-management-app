<?php

namespace App\Http\Resources\V1;

use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'description' => $this->description,
            'unit' => ['code' => $this->unit->value, 'label' => $this->unit->label()],
            'price' => $this->price(),
            'min_stock' => $this->min_stock,
            'max_stock' => $this->max_stock,
            'dimensions' => [
                'length_mm' => $this->length_mm,
                'width_mm' => $this->width_mm,
                'height_mm' => $this->height_mm,
                'weight_g' => $this->weight_g,
            ],
            'suppliers' => $this->whenLoaded('suppliers', fn () => $this->suppliers->map(fn (Supplier $supplier): array => [
                'id' => $supplier->id,
                'name' => $supplier->displayName(),
                'cost' => $supplier->terms->cost(),
                'lead_time_days' => $supplier->terms->lead_time_days,
                'supplier_sku' => $supplier->terms->supplier_sku,
            ])->all()),
            'updated_at' => $this->updated_at->toIso8601String(),
        ];
    }
}
