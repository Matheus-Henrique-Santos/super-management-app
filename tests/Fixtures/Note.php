<?php

namespace Tests\Fixtures;

use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Minimal tenant-owned model used to exercise BelongsToTenant without
 * depending on a real domain model.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $title
 */
class Note extends Model
{
    use BelongsToTenant;

    protected $fillable = ['title'];

    public static function createTable(): void
    {
        Schema::create('notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->timestamps();
        });
    }
}
