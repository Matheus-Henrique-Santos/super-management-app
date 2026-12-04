<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A rejected line of an import: which line, which column and why. Has no tenant
 * column of its own; it is always reached through its (tenant-scoped) import.
 *
 * @property int $id
 * @property int $product_import_id
 * @property int $line
 * @property string|null $field
 * @property string $message
 * @property Carbon|null $created_at
 * @property-read ProductImport $import
 */
class ProductImportError extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['*'];

    /**
     * @return BelongsTo<ProductImport, $this>
     */
    public function import(): BelongsTo
    {
        return $this->belongsTo(ProductImport::class, 'product_import_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['line' => 'integer'];
    }
}
