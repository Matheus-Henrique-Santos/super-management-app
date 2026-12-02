<?php

namespace App\Actions\Team;

use App\Enums\TenantRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ChangeMemberRole
{
    public function __construct(private readonly OwnerGuard $owners) {}

    public function handle(User $member, TenantRole $role): User
    {
        return DB::transaction(function () use ($member, $role): User {
            if ($role !== TenantRole::Owner) {
                $this->owners->ensureAnotherOwnerRemains($member);
            }

            $member->role = $role;
            $member->save();

            return $member;
        });
    }
}
