<?php

namespace App\Enums;

/**
 * Why a stock balance changed. Every movement in the ledger has exactly one type;
 * the sign of its quantity says whether stock came in (+) or went out (-).
 */
enum StockMovementType: string
{
    /** Goods received (purchase, return from a customer, opening balance). */
    case Receipt = 'receipt';

    /** Goods leaving the warehouse (consumption, sale, loss). */
    case Issue = 'issue';

    /** Correction after a physical count; may go either way. */
    case Adjustment = 'adjustment';

    /** Outgoing leg of a transfer between warehouses. */
    case TransferOut = 'transfer_out';

    /** Incoming leg of a transfer between warehouses. */
    case TransferIn = 'transfer_in';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'Entrada',
            self::Issue => 'Saída',
            self::Adjustment => 'Ajuste de inventário',
            self::TransferOut => 'Transferência (saída)',
            self::TransferIn => 'Transferência (entrada)',
        };
    }

    public function isTransfer(): bool
    {
        return $this === self::TransferOut || $this === self::TransferIn;
    }
}
