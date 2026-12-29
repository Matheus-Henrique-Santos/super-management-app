<?php

namespace App\Actions\Account;

use App\Models\User;
use App\Notifications\PasswordChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Puts a new password in place and ends what was opened with the old one: "keep me
 * connected" cookies here, open sessions in the next request of each one (the
 * AuthenticateSession middleware compares the password hash), and reset links still
 * waiting in an inbox.
 *
 * API tokens stay unless asked: they belong to the company's integrations, which would
 * stop for a routine change. Whoever suspects the account was used by someone else ticks
 * the box and the tokens they issued go in the same transaction as the password; the
 * e-mail says which of the two happened.
 */
final class ChangePassword
{
    /**
     * @return int how many API tokens that still worked were revoked (expired ones go too, uncounted)
     */
    public function handle(User $user, string $password, bool $revokeApiTokens = false): int
    {
        $revoked = DB::transaction(function () use ($user, $password, $revokeApiTokens): int {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            Password::deleteToken($user);

            if (! $revokeApiTokens) {
                return 0;
            }

            // Deleting the working ones first gives their exact number (a count FOR UPDATE is
            // refused by PostgreSQL); the expired ones go after, uncounted.
            $active = $user->activeApiTokens()->delete();
            $user->tokens()->delete();

            return $active;
        });

        $user->notify(new PasswordChanged(revokedApiTokens: $revoked));

        return $revoked;
    }
}
