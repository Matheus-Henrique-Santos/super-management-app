<?php

namespace App\Actions\Team;

use App\Enums\ApiAbility;
use App\Models\User;
use InvalidArgumentException;
use Laravel\Sanctum\NewAccessToken;

/**
 * Issues an API token for an integration of the owner's company.
 *
 * Tokens always carry an explicit list of abilities (never Sanctum's "*") and may
 * expire. The returned plain-text secret is the only time it exists outside the
 * hash in the database.
 */
final class IssueApiToken
{
    /**
     * @param  list<ApiAbility>  $abilities
     */
    public function handle(User $owner, string $name, array $abilities, ?int $expiresInDays = null): NewAccessToken
    {
        if (! $owner->role->canManageTeam()) {
            throw new InvalidArgumentException('Only owners issue API tokens.');
        }

        $name = trim($name);

        if ($name === '' || $abilities === []) {
            throw new InvalidArgumentException('An API token needs a name and at least one ability.');
        }

        $values = array_values(array_unique(array_map(fn (ApiAbility $ability): string => $ability->value, $abilities)));

        return $owner->createToken(
            $name,
            $values,
            $expiresInDays !== null ? now()->addDays($expiresInDays) : null,
        );
    }
}
