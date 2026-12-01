<?php

namespace App\Tenancy;

use App\Models\Tenant;
use App\Tenancy\Exceptions\TenancyViolation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Marks a model as owned by a tenant (single database, `tenant_id` column).
 *
 * - every query is scoped to the current tenant (see TenantScope);
 * - `tenant_id` is filled from the current tenant on create and must match it if set by hand;
 * - `tenant_id` can never change after creation.
 *
 * Keep `tenant_id` out of `$fillable`: it is never taken from user input.
 *
 * @mixin Model
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (Model $model): void {
            $current = app(CurrentTenant::class)->id();
            $given = $model->getAttributes()['tenant_id'] ?? null;

            if ($given === null) {
                if ($current === null) {
                    throw TenancyViolation::missingTenant($model::class);
                }

                $model->setAttribute('tenant_id', $current);

                return;
            }

            if ($current !== null && (int) $given !== $current) {
                throw TenancyViolation::crossTenantWrite($model::class, (int) $given, $current);
            }
        });

        static::updating(function (Model $model): void {
            if ($model->isDirty('tenant_id')) {
                throw TenancyViolation::tenantChange($model::class);
            }
        });
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Query across all tenants. Only for platform-level code (reports, maintenance commands).
     *
     * @return Builder<static>
     */
    public static function withoutTenancy(): Builder
    {
        return static::query()->withoutGlobalScope(TenantScope::class);
    }
}
