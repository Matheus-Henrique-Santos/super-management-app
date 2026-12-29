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
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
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
        $form = $request->safe()->only(['email', 'password', 'token']);

        // The same check as the page, so a wrong token costs one hash with or without an account
        // (the broker alone skips the hash when there is no account or no link).
        $status = $this->linkWorks((string) $form['email'], (string) $form['token'])
            ? null
            : Password::INVALID_TOKEN;

        $email = '';
        $revokeApiTokens = $request->boolean('revoke_api_tokens');
        $status ??= Password::reset(
            $form,
            function (User $user, string $password) use ($changePassword, $revokeApiTokens, &$email): void {
                $changePassword->handle($user, $password, $revokeApiTokens);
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

    /**
     * Does the same work in every case: the account and the pending link are always looked
     * up, and one hash is always checked (a decoy when there is no link), so the time of the
     * answer does not tell whether the e-mail has an account or a link waiting.
     */
    private function linkWorks(string $email, string $token): bool
    {
        $broker = Password::broker();

        if (! $broker instanceof PasswordBroker) {
            return true; // Unknown broker: the POST still checks the link.
        }

        $settings = (array) config('auth.passwords.'.config('auth.defaults.passwords'));

        if (($settings['driver'] ?? 'database') !== 'database') {
            $user = $broker->getUser(['email' => $email]);

            return $user !== null && $token !== '' && $broker->tokenExists($user, $token);
        }

        // Read before the lookups, so the cache read happens in every case too.
        $decoy = self::decoyHash();
        $user = $broker->getUser(['email' => $email]);
        $link = DB::connection(isset($settings['connection']) ? (string) $settings['connection'] : null)
            ->table((string) ($settings['table'] ?? 'password_reset_tokens'))
            ->where('email', $user?->getEmailForPasswordReset() ?? $email)
            ->first();
        $stored = $link?->token;
        $matches = Hash::check($token, is_string($stored) ? $stored : $decoy);

        if ($user === null || $link === null || $email === '' || $token === '' || ! $matches) {
            return false;
        }

        return Carbon::parse($link->created_at)->addMinutes((int) ($settings['expire'] ?? 60))->isFuture();
    }

    /** A hash of nothing anyone has, made once with the cost the real links use. */
    private static function decoyHash(): string
    {
        return (string) Cache::rememberForever(
            'password-reset-decoy:'.config('hashing.driver').':'.config('hashing.bcrypt.rounds'),
            fn (): string => (string) Hash::make(Str::random(64)),
        );
    }
}
