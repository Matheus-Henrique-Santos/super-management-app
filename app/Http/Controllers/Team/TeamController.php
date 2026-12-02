<?php

namespace App\Http\Controllers\Team;

use App\Enums\TenantRole;
use App\Http\Controllers\Controller;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class TeamController extends Controller
{
    public function __invoke(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('team.index', [
            'members' => User::query()
                ->where('tenant_id', $user->tenant_id)
                ->orderBy('name')
                ->get(),
            'invitations' => Invitation::query()
                ->pending()
                ->with('invitedBy')
                ->latest()
                ->get(),
            'roles' => TenantRole::options(),
            'canManage' => $user->can('manage-team'),
        ]);
    }
}
