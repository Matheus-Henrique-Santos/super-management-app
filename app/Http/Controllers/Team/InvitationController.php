<?php

namespace App\Http\Controllers\Team;

use App\Actions\Team\InviteMember;
use App\Http\Controllers\Controller;
use App\Http\Requests\Team\StoreInvitationRequest;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;

class InvitationController extends Controller
{
    public function store(StoreInvitationRequest $request, InviteMember $inviteMember): RedirectResponse
    {
        /** @var User $inviter */
        $inviter = $request->user();
        $email = $request->string('email')->toString();

        $inviteMember->handle($inviter, $email, $request->role());

        return to_route('team.index')->with('status', "Convite enviado para {$email}.");
    }

    /**
     * Route model binding goes through the tenant scope, so another company's
     * invitation is a 404 here, never a revocation.
     */
    public function destroy(Invitation $invitation): RedirectResponse
    {
        $invitation->delete();

        return to_route('team.index')->with('status', "Convite para {$invitation->email} cancelado.");
    }
}
