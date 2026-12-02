<?php

namespace App\Actions\Team;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class RemoveMember
{
    public function __construct(private readonly OwnerGuard $owners) {}

    public function handle(User $member): void
    {
        DB::transaction(function () use ($member): void {
            $this->owners->ensureAnotherOwnerRemains($member);

            $member->delete();
        });
    }
}
