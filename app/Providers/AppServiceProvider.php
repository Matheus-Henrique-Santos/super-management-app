<?php

namespace App\Providers;

use App\Api\TenantTokens;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;

class AppServiceProvider extends ServiceProvider
{
    /** Login attempts per minute from one address, whatever the account. */
    public const LOGIN_ATTEMPTS_PER_IP = 30;

    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Scoped: reset at the start of every request and queued job, so a tenant never leaks.
        $this->app->scoped(CurrentTenant::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Fail loudly in development on lazy loading, unknown attributes and silently discarded fills.
        Model::shouldBeStrict(! $this->app->isProduction());

        // The public contact form is an easy spam target: a handful of messages per visitor is plenty.
        RateLimiter::for('contact-form', fn (Request $request) => Limit::perMinute(5)->by((string) $request->ip()));

        // Team management: managers can see who is on the team, only owners change it.
        Gate::define('view-team', fn (User $user): bool => $user->role->canViewTeam());
        Gate::define('manage-team', fn (User $user): bool => $user->role->canManageTeam());

        // API tokens act for the whole company: same people who manage the team.
        Gate::define('manage-api-tokens', fn (User $user): bool => $user->role->canManageTeam());

        // The activity log shows every member's changes: owners only.
        Gate::define('view-audit-log', fn (User $user): bool => $user->role->canViewAuditLog());

        // Receipts, issues and transfers are open to every role; correcting a balance is not.
        Gate::define('adjust-stock', fn (User $user): bool => $user->role->canAdjustStock());

        // @invalid('form.name') on a field: aria-invalid + aria-describedby pointing to its error.
        Blade::directive('invalid', fn (string $key): string => "<?php echo \\App\\Support\\FieldError::attributes({$key}, \$errors ?? null); ?>");

        Route::pattern('invitation', '[0-9]+');
        Route::pattern('member', '[0-9]+');
        Route::pattern('supplier', '[0-9]+');
        Route::pattern('product', '[0-9]+');
        Route::pattern('warehouse', '[0-9]+');
        Route::pattern('purchaseOrder', '[0-9]+');
        Route::pattern('apiToken', '[0-9]+');

        // Users are not tenant-scoped (login needs them), so team routes bind
        // `{member}` to the current company explicitly: anyone else is a 404.
        Route::bind('member', fn (string $value): User => User::query()
            ->where('tenant_id', $this->app->make(CurrentTenant::class)->id())
            ->whereKey($value)
            ->firstOrFail());

        // Tokens are not tenant-scoped either: bind only those issued inside the company.
        Route::bind('apiToken', fn (string $value): PersonalAccessToken => TenantTokens::query($this->app->make(CurrentTenant::class)->id())
            ->whereKey($value)
            ->firstOrFail());

        // API: per token, so one noisy integration cannot starve the others of the same company.
        RateLimiter::for('api', function (Request $request): Limit {
            $token = $request->user()?->currentAccessToken();

            return Limit::perMinute(60)->by(
                $token instanceof PersonalAccessToken ? 'token:'.$token->getKey() : 'ip:'.$request->ip(),
            );
        });

        // Creating companies is cheap for bots and expensive for us.
        RateLimiter::for('registration', fn (Request $request) => Limit::perMinute(3)->by((string) $request->ip()));

        // On top of the per account + IP lock in LoginRequest: one address trying many accounts.
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(self::LOGIN_ATTEMPTS_PER_IP)->by((string) $request->ip()));

        // Asking for links sends e-mail; using them tries tokens.
        // Per IP and per e-mail typed (keyed by an HMAC; known or not, the same limit and the same
        // 429), so many addresses cannot flood one inbox. A short window: whoever spams someone's
        // e-mail blocks that person's own request for at most 10 minutes.
        RateLimiter::for('password-email', function (Request $request): array {
            $email = $request->input('email');
            $email = is_string($email) ? mb_strtolower(trim($email)) : '';

            return [
                Limit::perMinute(5)->by((string) $request->ip()),
                Limit::perMinutes(10, 3)->by('email:'.hash_hmac('sha256', $email, (string) config('app.key'))),
            ];
        });
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(10)->by((string) $request->ip()));

        // Opening the link checks the token (a hash), so it is not left open to guessing either.
        RateLimiter::for('password-reset-view', fn (Request $request) => Limit::perMinute(20)->by((string) $request->ip()));

        // Per account: the form asks for the current password, which must not be guessable there.
        RateLimiter::for('password-change', fn (Request $request) => Limit::perMinute(6)->by((string) $request->user()?->getAuthIdentifier()));

        TrustProxies::at(self::trustedProxies());
    }

    /**
     * Reads TRUSTED_PROXIES: "*" for any proxy, otherwise a comma separated list
     * (empty list = trust none; set on every boot so nothing leaks between apps).
     *
     * @return array<int, string>|string
     */
    public static function trustedProxies(): array|string
    {
        $value = config('app.trusted_proxies');
        $value = is_string($value) ? trim($value) : '';

        if ($value === '*') {
            return '*';
        }

        return array_values(array_filter(array_map(trim(...), explode(',', $value)), fn (string $proxy): bool => $proxy !== ''));
    }
}
