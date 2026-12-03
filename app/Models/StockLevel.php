<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Current balance of a product in a warehouse. A cache of the ledger: it is only
 * written by StockLedger, in the same transaction as the movement that changes it.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $product_id
 * @property int $warehouse_id
 * @property int $quantity
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Product $product
 * @property-read Warehouse $warehouse
 */
class StockLevel extends Model
{
    use BelongsToTenant;

    /** Nothing is mass assignable: balances only change through the ledger. */
    protected $guarded = ['*'];

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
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
