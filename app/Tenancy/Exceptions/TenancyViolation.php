<?php

namespace App\Tenancy\Exceptions;

use LogicException;

/**
 * Raised when code tries to write tenant-owned data outside the rules of tenancy.
 * These are programming errors, never user input errors, so they are not rendered as 4xx.
 */
final class TenancyViolation extends LogicException
{
    public static function missingTenant(string $model): self
    {
        return new self("Cannot create [{$model}] without a current tenant. Authenticate a user or wrap the code in CurrentTenant::runAs().");
    }

    public static function crossTenantWrite(string $model, int $given, int $current): self
    {
        return new self("Cannot create [{$model}] for tenant {$given} while acting as tenant {$current}.");
    }

    public static function tenantChange(string $model): self
    {
        return new self("The tenant of an existing [{$model}] cannot be changed.");
    }
}
