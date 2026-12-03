<?php

namespace App\Support;

use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * An amount in Brazilian reais, held as integer cents so prices and costs never
 * suffer floating point rounding. Immutable and never negative.
 */
final class Money implements JsonSerializable, Stringable
{
    /**
     * What people type in a price field: "12", "12,5", "1.234,56" or "1234.56".
     */
    private const INPUT_PATTERN = '/^(?:\d{1,3}(?:\.\d{3})+|\d+)(?:,\d{1,2})?$|^\d+\.\d{1,2}$/';

    /** Keeps amounts well inside a signed 64-bit integer column (R$ 10 trillion). */
    public const MAX_CENTS = 1_000_000_000_000_000;

    private function __construct(public readonly int $cents) {}

    public static function fromCents(int $cents): self
    {
        if ($cents < 0) {
            throw new InvalidArgumentException("Money cannot be negative, got {$cents} cents.");
        }

        if ($cents > self::MAX_CENTS) {
            throw new InvalidArgumentException("Money above the supported limit, got {$cents} cents.");
        }

        return new self($cents);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    /**
     * Parses an amount typed in Brazilian notation (comma for decimals, optional
     * dots for thousands). A lone dot followed by one or two digits is read as the
     * decimal separator, since that is what a pasted "19.90" means.
     */
    public static function parse(string $input): self
    {
        return self::tryParse($input)
            ?? throw new InvalidArgumentException("Invalid amount [{$input}].");
    }

    public static function tryParse(string $input): ?self
    {
        $input = trim(str_ireplace('R$', '', $input));

        if (preg_match(self::INPUT_PATTERN, $input) !== 1) {
            return null;
        }

        if (str_contains($input, ',')) {
            [$integer, $fraction] = explode(',', str_replace('.', '', $input));
        } elseif (preg_match('/^\d+\.\d{1,2}$/', $input) === 1) {
            [$integer, $fraction] = explode('.', $input);
        } else {
            [$integer, $fraction] = [str_replace('.', '', $input), ''];
        }

        $integer = ltrim($integer, '0');

        if (strlen($integer) > 16) {
            return null;
        }

        $cents = (int) $integer * 100 + (int) str_pad($fraction, 2, '0');

        return $cents <= self::MAX_CENTS ? new self($cents) : null;
    }

    public function add(self $other): self
    {
        return self::fromCents($this->cents + $other->cents);
    }

    public function multiply(int $quantity): self
    {
        if ($quantity < 0) {
            throw new InvalidArgumentException('Cannot multiply money by a negative quantity.');
        }

        return self::fromCents($this->cents * $quantity);
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents;
    }

    public function isZero(): bool
    {
        return $this->cents === 0;
    }

    /** "R$ 1.234,56" */
    public function format(): string
    {
        return 'R$ '.$this->toInput();
    }

    /** "1.234,56" — what an edit form shows back to the user. */
    public function toInput(): string
    {
        return number_format($this->cents / 100, 2, ',', '.');
    }

    public function __toString(): string
    {
        return $this->format();
    }

    /**
     * @return array{cents: int, formatted: string}
     */
    public function jsonSerialize(): array
    {
        return ['cents' => $this->cents, 'formatted' => $this->format()];
    }
}
