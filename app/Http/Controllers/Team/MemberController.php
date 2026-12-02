<?php

namespace App\Http\Controllers\Team;

use App\Actions\Team\ChangeMemberRole;
use App\Actions\Team\RemoveMember;
use App\Exceptions\TeamRuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Team\UpdateMemberRoleRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * `{member}` is bound to users of the current company only (see AppServiceProvider),
 * so a member id from another company is a 404.
 */
class MemberController extends Controller
{
    public function update(UpdateMemberRoleRequest $request, User $member, ChangeMemberRole $changeRole): RedirectResponse
    {
        try {
            $changeRole->handle($member, $request->role());
        } catch (TeamRuleViolation $violation) {
            return to_route('team.index')->withErrors(['team' => $violation->getMessage()]);
        }

        return to_route('team.index')->with('status', "{$member->name} agora é {$member->role->label()}.");
    }

    public function destroy(Request $request, User $member, RemoveMember $removeMember): RedirectResponse
    {
        try {
            $removeMember->handle($member);
        } catch (TeamRuleViolation $violation) {
            return to_route('team.index')->withErrors(['team' => $violation->getMessage()]);
        }

        if ($request->user()?->is($member)) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return to_route('site.index');
        }

        return to_route('team.index')->with('status', "{$member->name} foi removido(a) da equipe.");
    }
}
