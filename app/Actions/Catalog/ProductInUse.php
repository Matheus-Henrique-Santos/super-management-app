<?php

namespace App\Actions\Catalog;

use DomainException;

/**
 * The product still holds stock or is expected in an order: in the trash it would
 * leave the stock screens while its units kept counting in the panel and warehouses.
 */
final class ProductInUse extends DomainException
{
    private function __construct(string $message, public readonly string $userMessage)
    {
        parent::__construct($message);
    }

    /**
     * @param  list<string>  $warehouseCodes
     */
    public static function inStock(string $sku, array $warehouseCodes): self
    {
        return new self(
            "Product [{$sku}] still has stock.",
            "{$sku} ainda tem saldo em ".implode(', ', $warehouseCodes).'. Registre a saída ou a transferência em Estoque antes de excluir.',
        );
    }

    /**
     * @param  list<string>  $orderCodes
     */
    public static function onOrder(string $sku, array $orderCodes): self
    {
        return new self(
            "Product [{$sku}] is in purchase orders in progress.",
            "{$sku} está em pedido de compra em andamento (".implode(', ', $orderCodes).'). Receba ou cancele o pedido antes de excluir.',
        );
    }
}
