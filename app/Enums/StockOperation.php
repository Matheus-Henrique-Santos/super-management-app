<?php

namespace App\Enums;

/**
 * What a person records on the stock screen. A transfer becomes two ledger
 * movements (see StockMovementType); the others map one to one.
 */
enum StockOperation: string
{
    case Receipt = 'receipt';
    case Issue = 'issue';
    case Transfer = 'transfer';
    case Adjustment = 'adjustment';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'Entrada',
            self::Issue => 'Saída',
            self::Transfer => 'Transferência entre filiais',
            self::Adjustment => 'Ajuste de inventário',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $operation) {
            $options[$operation->value] = $operation->label();
        }

        return $options;
    }
}
