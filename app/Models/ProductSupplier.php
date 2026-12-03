<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Relations\Pivot;
use Illuminate\Support\Carbon;

/**
 * Purchasing terms of a product with one supplier: what it costs from them and
 * how many days they take to deliver. Read through `$product->suppliers` as `->terms`.
 *
 * @property int $id
 * @property int $product_id
 * @property int $supplier_id
 * @property int $cost_cents
 * @property int $lead_time_days
 * @property string|null $supplier_sku
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ProductSupplier extends Pivot
{
    public $incrementing = true;

    protected $table = 'product_supplier';

    public function cost(): Money
    {
        return Money::fromCents($this->cost_cents);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cost_cents' => 'integer',
            'lead_time_days' => 'integer',
        ];
    }
}
