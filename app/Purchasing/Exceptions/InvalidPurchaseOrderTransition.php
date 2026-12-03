<?php

namespace App\Purchasing\Exceptions;

use App\Enums\PurchaseOrderStatus;
use DomainException;

/**
 * A purchase order was asked to move to a status its life cycle does not allow
 * (submitting a cancelled order, receiving a draft, reopening a received one).
 */
final class InvalidPurchaseOrderTransition extends DomainException
{
    public function __construct(
        public readonly PurchaseOrderStatus $from,
        public readonly ?PurchaseOrderStatus $to,
        string $message,
    ) {
        parent::__construct($message);
    }

    public static function between(PurchaseOrderStatus $from, PurchaseOrderStatus $to): self
    {
        return new self($from, $to, "Um pedido {$from->label()} não pode passar para {$to->label()}.");
    }

    public static function cannotReceive(PurchaseOrderStatus $status): self
    {
        return new self($status, null, "Um pedido {$status->label()} não pode receber mercadorias.");
    }
}
