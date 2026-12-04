<?php

namespace App\Models;

use App\Enums\ProductImportStatus;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One uploaded CSV of products. Rows are processed in queued chunks; the counters
 * show progress and the result, and every rejected line is kept in `errors`.
 *
 * @property int $id
 * @property int $tenant_id
 * @property int|null $user_id
 * @property string $file_name
 * @property ProductImportStatus $status
 * @property string|null $batch_id
 * @property int $total_rows
 * @property int $processed_rows
 * @property int $created_count
 * @property int $updated_count
 * @property int $failed_count
 * @property Carbon|null $finished_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read User|null $user
 * @property-read Collection<int, ProductImportError> $errors
 */
class ProductImport extends Model
{
    use BelongsToTenant;

    protected $guarded = ['*'];

    protected $attributes = [
        'processed_rows' => 0,
        'created_count' => 0,
        'updated_count' => 0,
        'failed_count' => 0,
    ];

    /**
     * Called by the batch once every chunk has run (or given up). Runs outside any
     * request, so it addresses the row by id across tenants on purpose.
     */
    public static function finish(int $importId, bool $hadFailures): void
    {
        static::withoutTenancy()
            ->whereKey($importId)
            ->whereIn('status', [ProductImportStatus::Queued->value, ProductImportStatus::Processing->value])
            ->update([
                'status' => ($hadFailures ? ProductImportStatus::Failed : ProductImportStatus::Completed)->value,
                'finished_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function progressPercent(): int
    {
        if ($this->total_rows === 0) {
            return 100;
        }

        return (int) floor(min($this->processed_rows, $this->total_rows) * 100 / $this->total_rows);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<ProductImportError, $this>
     */
    public function errors(): HasMany
    {
        return $this->hasMany(ProductImportError::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ProductImportStatus::class,
            'total_rows' => 'integer',
            'processed_rows' => 'integer',
            'created_count' => 'integer',
            'updated_count' => 'integer',
            'failed_count' => 'integer',
            'finished_at' => 'datetime',
        ];
    }
}
