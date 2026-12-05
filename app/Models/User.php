<?php

namespace App\Models;

use App\Audit\Auditable;
use App\Enums\TenantRole;
use App\Tenancy\Exceptions\TenancyViolation;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/**
 * A person who signs in. Users are not tenant-scoped (login happens before a tenant
 * is known), but each one belongs to exactly one tenant and can never move to another.
 * `role` is kept out of $fillable: it only changes through the team actions.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property TenantRole $role
 * @property-read Tenant $tenant
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected static function booted(): void
    {
        static::updating(function (User $user): void {
            if ($user->isDirty('tenant_id')) {
                throw TenancyViolation::tenantChange(User::class);
            }
        });
    }

    /**
     * How the record is named in the activity log.
     */
    public function auditLabel(): string
    {
        return "{$this->name} <{$this->email}>";
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function hasRole(TenantRole $role): bool
    {
        return $this->role === $role;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => TenantRole::class,
        ];
    }
}
