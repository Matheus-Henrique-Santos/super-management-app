<?php

namespace App\Support;

use InvalidArgumentException;
use Stringable;

/**
 * A valid CNPJ (Brazilian company registry number), stored as 14 normalized characters.
 *
 * Supports both the classic numeric format and the alphanumeric one introduced by the
 * Receita Federal in July 2026 (IN RFB 2.229/2024): the 12 base characters may be
 * digits or uppercase letters, the last two are always numeric check digits. Each
 * character is worth its ASCII code minus 48, which keeps numeric CNPJs unchanged.
 */
final readonly class Cnpj implements Stringable
{
    private const BASE_PATTERN = '/^[0-9A-Z]{12}[0-9]{2}$/';

    private const WEIGHTS = [
        [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2],
        [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2],
    ];

    private function __construct(public string $value) {}

    /**
     * @throws InvalidArgumentException when the input is not a valid CNPJ
     */
    public static function fromString(string $input): self
    {
        $normalized = self::normalize($input);

        if (! self::isValid($normalized)) {
            throw new InvalidArgumentException("\"{$input}\" is not a valid CNPJ.");
        }

        return new self($normalized);
    }

    public static function tryFrom(?string $input): ?self
    {
        return $input !== null && self::isValid($input) ? new self(self::normalize($input)) : null;
    }

    /**
     * Strips the punctuation users type (". / -" and spaces) and uppercases letters.
     */
    public static function normalize(string $input): string
    {
        return strtoupper((string) preg_replace('/[\s.\/-]/', '', $input));
    }

    public static function isValid(string $input): bool
    {
        $cnpj = self::normalize($input);

        if (preg_match(self::BASE_PATTERN, $cnpj) !== 1) {
            return false;
        }

        // "00.000.000/0000-00", "11.111.111/1111-11"... pass the checksum but are not real.
        if (count(array_unique(str_split($cnpj))) === 1) {
            return false;
        }

        return substr($cnpj, 12) === self::checkDigits(substr($cnpj, 0, 12));
    }

    /**
     * Computes the two check digits for a 12-character base.
     */
    public static function checkDigits(string $base): string
    {
        foreach (self::WEIGHTS as $weights) {
            $sum = 0;

            foreach ($weights as $position => $weight) {
                $sum += (ord($base[$position]) - 48) * $weight;
            }

            $remainder = $sum % 11;
            $base .= $remainder < 2 ? '0' : (string) (11 - $remainder);
        }

        return substr($base, -2);
    }

    /**
     * "12.ABC.345/01DE-35".
     */
    public function formatted(): string
    {
        return sprintf(
            '%s.%s.%s/%s-%s',
            substr($this->value, 0, 2),
            substr($this->value, 2, 3),
            substr($this->value, 5, 3),
            substr($this->value, 8, 4),
            substr($this->value, 12, 2),
        );
    }

    public function isAlphanumeric(): bool
    {
        return ! ctype_digit($this->value);
    }

    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
