<?php

namespace App\Models;

use App\Audit\Auditable;
use App\Casts\AsCnpj;
use App\Enums\BrazilianState;
use App\Support\Cnpj;
use App\Support\Unaccented;
use App\Tenancy\BelongsToTenant;
use Database\Factories\SupplierFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * A company the tenant buys from. Identified by its CNPJ, unique per tenant.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string|null $trade_name
 * @property Cnpj $cnpj
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $city
 * @property BrazilianState|null $state
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 * @property-read ProductSupplier $terms Purchasing terms, present when loaded through Product::suppliers()
 */
class Supplier extends Model
{
    /** @use HasFactory<SupplierFactory> */
    use Auditable, BelongsToTenant, HasFactory, SoftDeletes;

    protected $fillable = ['name', 'trade_name', 'cnpj', 'email', 'phone', 'city', 'state'];

    /**
     * Name shown in lists: the trade name people know, falling back to the legal name.
     */
    public function displayName(): string
    {
        return $this->trade_name ?: $this->name;
    }

    /**
     * How the record is named in the activity log.
     */
    public function auditLabel(): string
    {
        return $this->displayName();
    }

    /**
     * Matches legal name or trade name (accents and case ignored), or CNPJ (typed with or
     * without punctuation).
     *
     * @param  Builder<Supplier>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        $pattern = '%'.addcslashes(Unaccented::term($term), '%_\\').'%';
        $cnpjFragment = Cnpj::normalize($term);

        $query->where(function ($query) use ($pattern, $cnpjFragment): void {
            $query->whereLike(new Unaccented($query->qualifyColumn('name')), $pattern)
                ->orWhereLike(new Unaccented($query->qualifyColumn('trade_name')), $pattern);

            if (preg_match('/^[0-9A-Z]+$/', $cnpjFragment) === 1) {
                $query->orWhereLike('cnpj', '%'.$cnpjFragment.'%');
            }
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cnpj' => AsCnpj::class,
            'state' => BrazilianState::class,
        ];
    }
}
