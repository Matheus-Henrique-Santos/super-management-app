<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Current balance of a product in a warehouse. A cache of the ledger: it is only
 * written by StockLedger, in the same transaction as the movement that changes it.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $product_id
 * @property int $warehouse_id
 * @property int $quantity
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at null for a product that never moved (StockLevel::scopeShortages)
 * @property-read Product $product
 * @property-read Warehouse $warehouse
 */
class StockLevel extends Model
{
    use BelongsToTenant;

    /** Nothing is mass assignable: balances only change through the ledger. */
    protected $guarded = ['*'];

    /**
     * Every active product below its minimum, in every warehouse, the same base the
     * panel and the replenishment use: a product that never moved has no balance row
     * and counts as zero, and what is in the trash is left out.
     *
     * @param  Builder<StockLevel>  $query
     */
    public function scopeShortages(Builder $query): void
    {
        $query->fromSub(
            DB::table('products as p')
                ->join('warehouses as w', 'w.tenant_id', '=', 'p.tenant_id')
                ->leftJoin('stock_levels as l', function ($join): void {
                    $join->on('l.product_id', '=', 'p.id')->on('l.warehouse_id', '=', 'w.id');
                })
                ->whereNull('p.deleted_at')
                ->whereRaw('COALESCE(l.quantity, 0) < p.min_stock')
                ->select('l.id', 'p.tenant_id', 'p.id as product_id', 'w.id as warehouse_id', 'l.created_at', 'l.updated_at')
                ->selectRaw('COALESCE(l.quantity, 0) AS quantity'),
            // Same name as the table, so the tenant scope and the other filters still apply.
            'stock_levels',
        );
    }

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
