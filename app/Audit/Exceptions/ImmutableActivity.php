<?php

namespace App\Audit\Exceptions;

use LogicException;

/**
 * Code tried to rewrite the activity log, which is append-only.
 */
final class ImmutableActivity extends LogicException
{
    public static function cannot(string $operation): self
    {
        return new self("The activity log is append-only: entries cannot be {$operation}d.");
    }
}
