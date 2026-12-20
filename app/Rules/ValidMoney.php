<?php

namespace App\Rules;

use App\Support\Money;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Accepts the price or cost of one unit typed in Brazilian notation ("12,50",
 * "1.234,56"), never negative and up to Money::MAX_UNIT_CENTS.
 */
class ValidMoney implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $money = is_string($value) ? Money::tryParse($value) : null;

        if ($money === null) {
            $fail('O :attribute deve ser um valor em reais, como 12,50 ou 1.234,56.');
        } elseif ($money->cents > Money::MAX_UNIT_CENTS) {
            $fail('O :attribute pode ser de no máximo '.Money::fromCents(Money::MAX_UNIT_CENTS)->format().'.');
        }
    }
}
