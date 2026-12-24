<?php

namespace App\Http\Controllers\Auth;

use App\Actions\Account\ChangePassword;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;

class ResetPasswordController extends Controller
{
    /**
     * A link that no longer works (expired, used or of an unknown e-mail) is said when the
     * page opens, before anyone types a new password; the same answer for the three cases.
     */
    public function edit(Request $request, string $token): View
    {
        $email = $request->query('email');
        $email = is_string($email) ? mb_strtolower(trim($email)) : '';

        return view('auth.reset-password', [
            'token' => $token,
            'email' => $email,
            'expired' => ! $this->linkWorks($email, $token),
        ]);
    }

    public function update(ResetPasswordRequest $request, ChangePassword $changePassword): RedirectResponse
    {
        $email = '';
        $status = Password::reset(
            $request->safe()->only(['email', 'password', 'token']),
            function (User $user, string $password) use ($changePassword, &$email): void {
                $changePassword->handle($user, $password);
                $email = $user->email;
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            // One message for an expired link, a used one and an e-mail without an account.
            throw ValidationException::withMessages([
                'email' => 'Este link não vale mais. Peça um novo em "Esqueci minha senha".',
            ]);
        }

        if (Auth::guard('web')->check()) {
            // The link may be opened by someone signed in, even into another account.
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        } else {
            // Keeps the page the visitor was going to before being sent to the login.
            $request->session()->regenerate();
        }

        // The login comes with the account's e-mail: only the new password is left to type.
        return to_route('login')
            ->withInput(['login' => $email])
            ->with('status', 'Senha alterada. Entre com a nova senha.');
    }

    private function linkWorks(string $email, string $token): bool
    {
        if ($email === '' || $token === '') {
            return false;
        }

        $broker = Password::broker();

        if (! $broker instanceof PasswordBroker) {
            return true; // Unknown broker: the POST still checks the link.
        }

        $user = $broker->getUser(['email' => $email]);

        return $user !== null && $broker->tokenExists($user, $token);
    }
}
