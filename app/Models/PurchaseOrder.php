<?php

namespace App\Models;

use App\Audit\Auditable;
use App\Enums\PurchaseOrderStatus;
use App\Purchasing\Exceptions\InvalidPurchaseOrderTransition;
use App\Support\Money;
use App\Tenancy\BelongsToTenant;
use Database\Factories\PurchaseOrderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An order placed with a supplier, delivered to one warehouse.
 *
 * Built and changed only through the actions in App\Actions\Purchasing. The status
 * follows PurchaseOrderStatus; the model refuses any other transition, whichever
 * code path tries it.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int $number
 * @property int $supplier_id
 * @property int $warehouse_id
 * @property int|null $created_by
 * @property PurchaseOrderStatus $status
 * @property Carbon|null $expected_on
 * @property string|null $notes
 * @property Carbon|null $submitted_at
 * @property Carbon|null $received_at
 * @property Carbon|null $cancelled_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Supplier $supplier
 * @property-read Warehouse $warehouse
 * @property-read User|null $creator
 * @property-read Collection<int, PurchaseOrderItem> $items
 * @property-read Collection<int, PurchaseReceipt> $receipts
 */
class PurchaseOrder extends Model
{
    /** @use HasFactory<PurchaseOrderFactory> */
    use Auditable, BelongsToTenant, HasFactory;

    /** Number, status and dates are set by the purchasing actions, never from input. */
    protected $fillable = ['supplier_id', 'warehouse_id', 'expected_on', 'notes'];

    protected $attributes = [
        'status' => 'draft',
    ];

    /** "PC-000042" */
    public function code(): string
    {
        return 'PC-'.str_pad((string) $this->number, 6, '0', STR_PAD_LEFT);
    }

    /**
     * How the record is named in the activity log.
     */
    public function auditLabel(): string
    {
        return $this->code();
    }

    /**
     * Moves to the next status and stamps when it happened. Does not save.
     */
    public function transitionTo(PurchaseOrderStatus $next): void
    {
        if (! $this->status->canTransitionTo($next)) {
            throw InvalidPurchaseOrderTransition::between($this->status, $next);
        }

        $this->status = $next;

        $stampedAt = match ($next) {
            PurchaseOrderStatus::Submitted => 'submitted_at',
            PurchaseOrderStatus::Received => 'received_at',
            PurchaseOrderStatus::Cancelled => 'cancelled_at',
            default => null,
        };

        if ($stampedAt !== null) {
            $this->setAttribute($stampedAt, now());
        }
    }

    /**
     * Ordered total at the agreed costs. Needs the items loaded.
     */
    public function total(): Money
    {
        return $this->items->reduce(
            fn (Money $total, PurchaseOrderItem $item): Money => $total->add($item->total()),
            Money::zero(),
        );
    }

    /**
     * @return BelongsTo<Supplier, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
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
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<PurchaseOrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class)->orderBy('id');
    }

    /**
     * @return HasMany<PurchaseReceipt, $this>
     */
    public function receipts(): HasMany
    {
        return $this->hasMany(PurchaseReceipt::class)->orderBy('id');
    }

    /**
     * Orders still waiting for goods.
     *
     * @param  Builder<PurchaseOrder>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereIn('status', [PurchaseOrderStatus::Submitted, PurchaseOrderStatus::PartiallyReceived]);
    }

    /**
     * Orders written but not sent to the supplier yet.
     *
     * @param  Builder<PurchaseOrder>  $query
     */
    public function scopeDraft(Builder $query): void
    {
        $query->where('status', PurchaseOrderStatus::Draft);
    }

    protected static function booted(): void
    {
        // Last line of defence: even a forceFill cannot skip the life cycle.
        static::updating(function (PurchaseOrder $order): void {
            if (! $order->isDirty('status')) {
                return;
            }

            $from = PurchaseOrderStatus::from((string) $order->getRawOriginal('status'));

            if (! $from->canTransitionTo($order->status)) {
                throw InvalidPurchaseOrderTransition::between($from, $order->status);
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PurchaseOrderStatus::class,
            'number' => 'integer',
            'expected_on' => 'date',
            'submitted_at' => 'datetime',
            'received_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }
}
