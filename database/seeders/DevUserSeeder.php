<?php

namespace Database\Seeders;

use App\Enums\TenantRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * The development login: user "Matheus", password "123", owner of the demo company.
 *
 * Runs only in the local environment (or with DEV_SEED_USER=true) and never in
 * production. It is created here, directly, because "123" would never pass the
 * password rules of the sign up form, which still apply to everyone else.
 * Safe to run more than once.
 */
class DevUserSeeder extends Seeder
{
    public const USERNAME = 'Matheus';

    public const PASSWORD = '123';

    public const EMAIL = 'matheus@supergestao.test';

    public static function shouldRun(): bool
    {
        if (app()->isProduction()) {
            return false;
        }

        return app()->environment('local') || config('app.dev_seed_user') === true;
    }

    public function run(): void
    {
        if (! self::shouldRun()) {
            return;
        }

        $tenant = Tenant::query()->where('slug', 'empresa-demo')->first()
            ?? Tenant::create(['name' => 'Empresa Demo']);

        $user = User::query()->whereRaw('lower(username) = ?', [mb_strtolower(self::USERNAME)])->first()
            ?? $tenant->users()->make();

        $user->forceFill([
            'name' => $user->exists ? $user->name : self::USERNAME,
            'username' => self::USERNAME,
            'email' => $user->exists ? $user->email : self::EMAIL,
            'role' => TenantRole::Owner,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ]);

        // Re-hashing on every run would rewrite the row (and the activity log) for nothing.
        if (! $user->exists || ! Hash::check(self::PASSWORD, $user->password)) {
            $user->password = Hash::make(self::PASSWORD);
        }

        $user->save();
    }
}
