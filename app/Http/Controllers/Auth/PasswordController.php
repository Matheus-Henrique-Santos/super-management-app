<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Account\ChangePassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Whoever is signed in, in any role, changes their own password.
 */
class PasswordController extends Controller
{
    public function edit(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        // Only owners hold tokens (they die with the role); expired ones no longer open anything.
        $activeApiTokens = $user->role->canManageTeam()
            ? $user->tokens()->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))->count()
            : 0;

        return view('auth.change-password', ['activeApiTokens' => $activeApiTokens]);
    }

    public function update(ChangePasswordRequest $request, ChangePassword $changePassword): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $revoked = $changePassword->handle($user, $request->string('password')->toString(), $request->boolean('revoke_api_tokens'));

        // This browser stays in, with a new session id; the others do not. "Keep me connected"
        // needs a new cookie, since the old one stopped working with the old password.
        $guard = Auth::guard('web');

        $request->cookies->has($guard->getRecallerName())
            ? $guard->login($user, remember: true)
            : $request->session()->regenerate();

        $status = 'Senha alterada. Os outros aparelhos em que você tinha entrado foram desconectados.';

        if ($revoked > 0) {
            $status .= $revoked === 1 ? ' O token de API foi revogado.' : " Os {$revoked} tokens de API foram revogados.";
        }

        return to_route('account.password.edit')->with('status', $status);
    }
}
