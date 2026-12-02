<?php

namespace App\Actions\Team;

use App\Enums\TenantRole;
use App\Exceptions\TeamRuleViolation;
use App\Models\User;

/**
 * Keeps every company with at least one owner.
 *
 * Must run inside a transaction: the owner rows are locked so two owners demoting
 * each other at the same time cannot both succeed and leave the company orphaned.
 */
final class OwnerGuard
{
    public function ensureAnotherOwnerRemains(User $member): void
    {
        $ownerIds = User::query()
            ->where('tenant_id', $member->tenant_id)
            ->where('role', TenantRole::Owner)
            ->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');

        if ($ownerIds->contains($member->id) && $ownerIds->count() === 1) {
            throw TeamRuleViolation::lastOwner();
        }
    }
}
