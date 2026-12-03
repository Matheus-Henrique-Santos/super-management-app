<?php

namespace App\Purchasing\Exceptions;

use App\Models\PurchaseOrderItem;
use DomainException;

/**
 * More goods were reported than are still pending on a line. Checked with the
 * order locked, so two people receiving the same delivery cannot both get through.
 */
final class OverReceipt extends DomainException
{
    public function __construct(
        public readonly int $itemId,
        public readonly int $pending,
        public readonly int $requested,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function for(PurchaseOrderItem $item, int $requested): self
    {
        $pending = $item->pendingQuantity();

        return new self(
            $item->id,
            $pending,
            $requested,
            "Recebimento acima do pedido para {$item->product->name}: pendente {$pending}, informado {$requested}.",
        );
    }
}
