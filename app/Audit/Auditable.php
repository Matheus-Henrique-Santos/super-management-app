<?php

namespace App\Audit;

use Illuminate\Database\Eloquent\Model;

/**
 * Records every create, update, delete and restore of the model in its company's
 * activity log, inside the same database transaction as the change itself.
 *
 * A model may define `auditLabel(): string` (how the record is named in the log)
 * and `auditExclude(): list<string>` (extra fields never to log). Hidden fields,
 * passwords, tokens and timestamps are always left out.
 *
 * @mixin Model
 */
trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(fn (Model $model) => app(ActivityRecorder::class)->created($model));
        static::updated(fn (Model $model) => app(ActivityRecorder::class)->updated($model));
        static::deleted(fn (Model $model) => app(ActivityRecorder::class)->deleted($model));

        // Only fired by models using SoftDeletes.
        static::registerModelEvent('restored', fn (Model $model) => app(ActivityRecorder::class)->restored($model));
    }
}
