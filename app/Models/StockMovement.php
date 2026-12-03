<?php

namespace App\Models;

use App\Enums\StockMovementType;
use App\Inventory\Exceptions\ImmutableStockMovement;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One line of the stock ledger. Append-only: a mistake is fixed with a new
 * movement (an adjustment), never by editing or deleting history. The model
 * refuses updates and deletes, and PostgreSQL enforces the same with a trigger.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $product_id
 * @property int $warehouse_id
 * @property int|null $user_id
 * @property StockMovementType $type
 * @property int $quantity Signed: positive in, negative out
 * @property int $balance_after
 * @property string|null $reason
 * @property string|null $transfer_id
 * @property Carbon $created_at
 * @property-read Product $product
 * @property-read Warehouse $warehouse
 * @property-read User|null $user
 */
class StockMovement extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    /** Only StockLedger creates movements, with explicit attributes. */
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected static function booted(): void
    {
        static::updating(fn (): never => throw ImmutableStockMovement::cannot('update'));
        static::deleting(fn (): never => throw ImmutableStockMovement::cannot('delete'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => StockMovementType::class,
            'quantity' => 'integer',
            'balance_after' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
