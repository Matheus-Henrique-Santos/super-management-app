<?php

namespace App\Actions\Team;

use App\Exceptions\TeamRuleViolation;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Turns an invitation into a user of the inviting company, exactly once.
 *
 * Runs before anyone is signed in, so the invitation is loaded outside the tenant
 * scope; the tenant and role come from the stored invitation, never from the request.
 */
final class AcceptInvitation
{
    public function handle(int $invitationId, string $name, string $password): User
    {
        return DB::transaction(function () use ($invitationId, $name, $password): User {
            /** @var Invitation|null $invitation */
            $invitation = Invitation::withoutTenancy()->lockForUpdate()->find($invitationId);

            if ($invitation === null || ! $invitation->isPending()) {
                throw TeamRuleViolation::invitationUnavailable();
            }

            if (User::query()->where('email', $invitation->email)->exists()) {
                throw TeamRuleViolation::emailTaken();
            }

            $user = new User([
                'name' => $name,
                'email' => $invitation->email,
                'password' => $password,
            ]);
            $user->forceFill([
                'tenant_id' => $invitation->tenant_id,
                'role' => $invitation->role,
                // The link reached this inbox, which proves the address.
                'email_verified_at' => now(),
            ])->save();

            $invitation->accepted_at = now();
            $invitation->save();

            return $user;
        });
    }
}
