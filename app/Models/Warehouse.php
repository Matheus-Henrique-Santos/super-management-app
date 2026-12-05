<?php

namespace App\Models;

use App\Audit\Auditable;
use App\Enums\BrazilianState;
use App\Tenancy\BelongsToTenant;
use Database\Factories\WarehouseFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * A place where the company keeps stock (head office, branch, distribution center).
 * Identified by a short code unique per tenant. Warehouses are never deleted:
 * the stock ledger keeps pointing at them.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $code
 * @property string $name
 * @property string|null $city
 * @property BrazilianState|null $state
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Warehouse extends Model
{
    /** @use HasFactory<WarehouseFactory> */
    use Auditable, BelongsToTenant, HasFactory;

    public const CODE_PATTERN = '/^[A-Z0-9][A-Z0-9-]{0,11}$/';

    protected $fillable = ['code', 'name', 'city', 'state'];

    /**
     * " cd sul " → "CD-SUL".
     */
    public static function normalizeCode(string $code): string
    {
        return (string) preg_replace('/\s+/', '-', mb_strtoupper(trim($code)));
    }

    public function label(): string
    {
        return "{$this->code} — {$this->name}";
    }

    /**
     * How the record is named in the activity log.
     */
    public function auditLabel(): string
    {
        return $this->label();
    }

    /**
     * @return HasMany<StockLevel, $this>
     */
    public function stockLevels(): HasMany
    {
        return $this->hasMany(StockLevel::class);
    }

    protected static function booted(): void
    {
        static::saving(function (Warehouse $warehouse): void {
            $code = (string) $warehouse->getAttribute('code');

            if (preg_match(self::CODE_PATTERN, $code) !== 1) {
                throw new InvalidArgumentException("Invalid warehouse code [{$code}].");
            }
        });
    }

    /**
     * @return Attribute<string, string>
     */
    protected function code(): Attribute
    {
        return Attribute::make(set: fn (string $value): string => self::normalizeCode($value));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'state' => BrazilianState::class,
        ];
    }
}
