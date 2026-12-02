<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Team\AcceptInvitation;
use App\Exceptions\TeamRuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AcceptInvitationRequest;
use App\Models\Invitation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Reached through the temporary signed link from the invitation e-mail. The
 * `signed` middleware rejects tampered or expired links before we get here.
 */
class AcceptInvitationController extends Controller
{
    public function show(Request $request, int $invitation): View|Response
    {
        $model = Invitation::withoutTenancy()->with('tenant')->findOrFail($invitation);

        if (! $model->isPending()) {
            return response()->view('invitations.unavailable', status: 410);
        }

        return view('invitations.accept', [
            'invitation' => $model,
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(AcceptInvitationRequest $request, int $invitation, AcceptInvitation $acceptInvitation): RedirectResponse|Response
    {
        try {
            $user = $acceptInvitation->handle(
                $invitation,
                $request->string('name')->toString(),
                $request->string('password')->toString(),
            );
        } catch (TeamRuleViolation $violation) {
            return response()->view('invitations.unavailable', ['reason' => $violation->getMessage()], 410);
        }

        Auth::login($user);
        $request->session()->regenerate();

        return to_route('dashboard')->with('status', 'Bem-vindo(a) à equipe!');
    }
}
