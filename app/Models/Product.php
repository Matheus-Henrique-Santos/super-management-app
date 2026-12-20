<?php

namespace App\Models;

use App\Audit\Auditable;
use App\Enums\ProductUnit;
use App\Support\Money;
use App\Support\Unaccented;
use App\Tenancy\BelongsToTenant;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Something the company buys and keeps in stock. Identified by a SKU unique per tenant.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $sku
 * @property string $name
 * @property string|null $description
 * @property ProductUnit $unit
 * @property int $price_cents
 * @property int $min_stock
 * @property int|null $max_stock
 * @property int|null $length_mm
 * @property int|null $width_mm
 * @property int|null $height_mm
 * @property int|null $weight_g
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Collection<int, Supplier> $suppliers
 * @property-read Collection<int, StockLevel> $stockLevels
 */
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use Auditable, BelongsToTenant, HasFactory, SoftDeletes;

    public const SKU_PATTERN = '/^[A-Z0-9][A-Z0-9._-]{0,39}$/';

    /** Upper bound for min/max stock, shared by the form and the CSV import. */
    public const MAX_QUANTITY = 1_000_000;

    protected $fillable = [
        'sku', 'name', 'description', 'unit', 'price_cents', 'min_stock', 'max_stock',
        'length_mm', 'width_mm', 'height_mm', 'weight_g',
    ];

    protected $attributes = [
        'min_stock' => 0,
    ];

    /**
     * "  cx-12 a " → "CX-12-A": trimmed, upper case, inner spaces as dashes.
     */
    public static function normalizeSku(string $sku): string
    {
        return (string) preg_replace('/\s+/', '-', mb_strtoupper(trim($sku)));
    }

    /**
     * How the record is named in the activity log.
     */
    public function auditLabel(): string
    {
        return "{$this->sku} — {$this->name}";
    }

    public function price(): Money
    {
        return Money::fromCents($this->price_cents);
    }

    /**
     * @return BelongsToMany<Supplier, $this, ProductSupplier, 'terms'>
     */
    public function suppliers(): BelongsToMany
    {
        return $this->belongsToMany(Supplier::class)
            ->using(ProductSupplier::class)
            ->as('terms')
            ->withPivot(['id', 'cost_cents', 'lead_time_days', 'supplier_sku'])
            ->withTimestamps();
    }

    /**
     * Balance per warehouse. Read-only here: stock only changes through StockLedger.
     *
     * @return HasMany<StockLevel, $this>
     */
    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    /**
     * Matches name (accents and case ignored) or SKU.
     *
     * @param  Builder<Product>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        $pattern = '%'.addcslashes(Unaccented::term($term), '%_\\').'%';

        $query->where(function ($query) use ($pattern, $term): void {
            $query->whereLike(new Unaccented($query->qualifyColumn('name')), $pattern)
                ->orWhereLike('sku', '%'.addcslashes(self::normalizeSku($term), '%_\\').'%');
        });
    }

    protected static function booted(): void
    {
        // Same rule as the database CHECK constraint, so every driver and code path agrees.
        static::saving(function (Product $product): void {
            if ($product->max_stock !== null && $product->min_stock > $product->max_stock) {
                throw new InvalidArgumentException('The minimum stock cannot be above the maximum stock.');
            }

            if ($product->price_cents < 0) {
                throw new InvalidArgumentException('The price cannot be negative.');
            }

            $sku = (string) $product->getAttribute('sku');

            if (preg_match(self::SKU_PATTERN, $sku) !== 1) {
                throw new InvalidArgumentException("Invalid SKU [{$sku}].");
            }
        });
    }

    /**
     * @return Attribute<string, string>
     */
    protected function sku(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => self::normalizeSku($value));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'unit' => ProductUnit::class,
            'price_cents' => 'integer',
            'min_stock' => 'integer',
            'max_stock' => 'integer',
            'length_mm' => 'integer',
            'width_mm' => 'integer',
            'height_mm' => 'integer',
            'weight_g' => 'integer',
        ];
    }
}
