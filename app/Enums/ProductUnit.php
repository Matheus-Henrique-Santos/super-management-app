<?php

namespace App\Enums;

/**
 * Unit in which a product is bought, stored and counted. Stock quantities are
 * whole numbers of this unit (a product sold by the gram should use "g", not
 * fractions of "kg"), which keeps the stock ledger in exact integer arithmetic.
 */
enum ProductUnit: string
{
    case Unit = 'un';
    case Kilogram = 'kg';
    case Gram = 'g';
    case Box = 'cx';
    case Meter = 'm';
    case Liter = 'l';

    public function label(): string
    {
        return match ($this) {
            self::Unit => 'Unidade',
            self::Kilogram => 'Quilograma',
            self::Gram => 'Grama',
            self::Box => 'Caixa',
            self::Meter => 'Metro',
            self::Liter => 'Litro',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $unit) {
            $options[$unit->value] = "{$unit->label()} ({$unit->value})";
        }

        return $options;
    }
}
