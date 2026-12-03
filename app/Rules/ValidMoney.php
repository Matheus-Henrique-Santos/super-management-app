<?php

namespace App\Rules;

use App\Support\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Accepts an amount typed in Brazilian notation ("12,50", "1.234,56"), never negative.
 */
class ValidMoney implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || Money::tryParse($value) === null) {
            $fail('O :attribute deve ser um valor em reais, como 12,50 ou 1.234,56.');
        }
    }
}
