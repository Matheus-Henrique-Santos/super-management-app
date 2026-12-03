<?php

namespace App\Casts;

use App\Support\Cnpj;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Reads the column as a Cnpj value object and only ever writes the normalized
 * 14 characters, so an invalid or formatted CNPJ can never reach the database.
 *
 * @implements CastsAttributes<Cnpj, Cnpj|string>
 */
class AsCnpj implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Cnpj
    {
        return $value === null ? null : Cnpj::fromString((string) $value);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return match (true) {
            $value === null => null,
            $value instanceof Cnpj => $value->value,
            is_string($value) => Cnpj::fromString($value)->value,
            default => throw new InvalidArgumentException("The {$key} attribute must be a CNPJ string."),
        };
    }
}
