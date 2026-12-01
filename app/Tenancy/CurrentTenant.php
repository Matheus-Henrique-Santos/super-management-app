<?php

namespace App\Tenancy;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

/**
 * Answers "which company is this request (or job) acting for?".
 *
 * By default the tenant comes from the authenticated user, resolved lazily so it
 * works no matter where middleware such as route model binding runs. Console
 * commands and queued jobs, which have no user, opt in explicitly with runAs().
 * Registered as a scoped binding, so the state never leaks between requests or jobs.
 */
final class CurrentTenant
{
    private ?Tenant $override = null;

    public function __construct(private readonly AuthFactory $auth) {}

    public function id(): ?int
    {
        if ($this->override !== null) {
            return $this->override->id;
        }

        $user = $this->auth->guard()->user();

        return $user instanceof User ? $user->tenant_id : null;
    }

    public function get(): ?Tenant
    {
        if ($this->override !== null) {
            return $this->override;
        }

        $user = $this->auth->guard()->user();

        return $user instanceof User ? $user->loadMissing('tenant')->tenant : null;
    }

    public function check(): bool
    {
        return $this->id() !== null;
    }

    /**
     * Run a callback acting as the given tenant, restoring the previous context afterwards.
     *
     * @template TReturn
     *
     * @param  callable(Tenant): TReturn  $callback
     * @return TReturn
     */
    public function runAs(Tenant $tenant, callable $callback): mixed
    {
        $previous = $this->override;
        $this->override = $tenant;

        try {
            return $callback($tenant);
        } finally {
            $this->override = $previous;
        }
    }
}
