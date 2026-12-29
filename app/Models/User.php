<?php

namespace App\Models;

use App\Audit\Auditable;
use App\Enums\TenantRole;
use App\Notifications\ResetPasswordLink;
use App\Tenancy\Exceptions\TenancyViolation;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;
use SensitiveParameter;

/**
 * A person who signs in. Users are not tenant-scoped (login happens before a tenant
 * is known), but each one belongs to exactly one tenant and can never move to another.
 * `role` is kept out of $fillable: it only changes through the team actions.
 *
 * API tokens belong to the owner who issued them and die with that role: removing
 * the member or demoting them from owner revokes every token they issued.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $name
 * @property string|null $username
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property TenantRole $role
 * @property-read Tenant $tenant
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use Auditable, HasApiTokens, HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected static function booted(): void
    {
        static::updating(function (User $user): void {
            if ($user->isDirty('tenant_id')) {
                throw TenancyViolation::tenantChange(User::class);
            }
        });

        static::updated(function (User $user): void {
            if ($user->wasChanged('role') && $user->role !== TenantRole::Owner) {
                $user->tokens()->delete();
            }
        });

        static::deleting(function (User $user): void {
            $user->tokens()->delete();
        });
    }

    /**
     * Called by the password broker with the plain token, the only time it exists.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordLink($token));
    }

    /**
     * How the record is named in the activity log.
     */
    public function auditLabel(): string
    {
        return "{$this->name} <{$this->email}>";
    }

    /**
     * Tokens that still open the API: expired ones stay in the table (nothing prunes them)
     * but no integration depends on them.
     *
     * @return MorphMany<PersonalAccessToken, $this>
     */
    public function activeApiTokens(): MorphMany
    {
        return $this->tokens()->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()));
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
