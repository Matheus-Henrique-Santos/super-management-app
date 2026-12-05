<?php

namespace App\Api;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * API tokens are not tenant-scoped by themselves (Sanctum looks them up before any
 * tenant is known), so every query from the team screens goes through here: tokens
 * issued by members of one company, and nothing else.
 */
final class TenantTokens
{
    /**
     * @return Builder<PersonalAccessToken>
     */
    public static function query(?int $tenantId): Builder
    {
        return PersonalAccessToken::query()->whereHasMorph(
            'tokenable',
            [User::class],
            fn ($query) => $query->where('tenant_id', $tenantId),
        );
    }
}
