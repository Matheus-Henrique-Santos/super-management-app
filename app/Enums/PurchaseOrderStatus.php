<?php

namespace App\Enums;

/**
 * Life cycle of a purchase order:
 *
 *     draft ──▶ submitted ──▶ partially_received ──▶ received
 *       │           │                 │
 *       └───────────┴─────────────────┴──▶ cancelled
 *
 * Received and cancelled are final. Cancelling a partially received order closes
 * what is still pending; what already arrived stays in stock (the ledger is append-only).
 */
enum PurchaseOrderStatus: string
{
    /** Being put together; lines can still change. */
    case Draft = 'draft';

    /** Sent to the supplier, waiting for the goods. */
    case Submitted = 'submitted';

    /** Some of the goods arrived. */
    case PartiallyReceived = 'partially_received';

    /** Every line arrived in full. */
    case Received = 'received';

    /** Given up before arriving in full. */
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Rascunho',
            self::Submitted => 'Enviado',
            self::PartiallyReceived => 'Recebido parcialmente',
            self::Received => 'Recebido',
            self::Cancelled => 'Cancelado',
        };
    }

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Draft => [self::Submitted, self::Cancelled],
            self::Submitted => [self::PartiallyReceived, self::Received, self::Cancelled],
            self::PartiallyReceived => [self::Received, self::Cancelled],
            self::Received, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    /** Goods can be received against the order. */
    public function canReceive(): bool
    {
        return $this === self::Submitted || $this === self::PartiallyReceived;
    }

    /** Waiting for goods from the supplier. */
    public function isOpen(): bool
    {
        return $this->canReceive();
    }

    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }
}
