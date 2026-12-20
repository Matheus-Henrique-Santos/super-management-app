<?php

namespace App\Purchasing\Exceptions;

use App\Models\Product;
use InvalidArgumentException;

/**
 * Input a purchase order cannot be built or received from, whatever its status:
 * records from another company, empty orders, unknown lines.
 *
 * Forms and API requests validate these first, but a record can still change
 * between validation and the write (a product moved to the trash by a colleague a
 * second earlier). So besides the technical message, each case carries the input
 * it concerns and a message for people: screens turn it into a field error and the
 * API into a 422, never a 500.
 */
final class InvalidPurchaseOrder extends InvalidArgumentException
{
    /** The supplier of the order. */
    public const FIELD_SUPPLIER = 'supplier';

    /** The order lines as a whole (or a receipt's quantities). */
    public const FIELD_LINES = 'lines';

    /**
     * @param  self::FIELD_*  $field
     */
    private function __construct(
        string $message,
        public readonly string $field,
        public readonly string $userMessage,
    ) {
        parent::__construct($message);
    }

    public static function tenantMismatch(): self
    {
        return new self(
            'Supplier, warehouse and products must belong to the same company.',
            self::FIELD_LINES,
            'Fornecedor, filial e produtos precisam ser da sua empresa.',
        );
    }

    public static function supplierUnavailable(): self
    {
        return new self(
            'The supplier is in the trash and cannot receive new orders.',
            self::FIELD_SUPPLIER,
            'Este fornecedor foi excluído e não pode receber pedidos.',
        );
    }

    public static function productUnavailable(Product $product): self
    {
        return new self(
            "Product [{$product->sku}] is in the trash and cannot be ordered.",
            self::FIELD_LINES,
            "O produto {$product->sku} foi excluído e não pode ser pedido.",
        );
    }

    public static function noLines(): self
    {
        return new self('A purchase order needs at least one line.', self::FIELD_LINES, 'Inclua ao menos um produto.');
    }

    public static function duplicateProduct(Product $product): self
    {
        return new self(
            "Product [{$product->sku}] appears more than once; use a single line with the total quantity.",
            self::FIELD_LINES,
            "O produto {$product->sku} aparece mais de uma vez: use uma linha só com a quantidade total.",
        );
    }

    public static function quantityMustBePositive(int $quantity): self
    {
        return new self(
            "Quantity must be a positive whole number, got {$quantity}.",
            self::FIELD_LINES,
            'As quantidades precisam ser números inteiros maiores que zero.',
        );
    }

    public static function missingCost(Product $product): self
    {
        return new self(
            "No unit cost given for [{$product->sku}] and the supplier has no cost registered for it.",
            self::FIELD_LINES,
            "Informe o custo de {$product->sku}: o fornecedor não tem custo cadastrado para ele.",
        );
    }

    public static function totalTooLarge(Product $product): self
    {
        return new self(
            "The order total goes past the supported limit at [{$product->sku}].",
            self::FIELD_LINES,
            "O total do pedido passa do limite em {$product->sku}: confira a quantidade e o custo unitário.",
        );
    }

    public static function nothingToReceive(): self
    {
        return new self(
            'A receipt needs at least one line with a positive quantity.',
            self::FIELD_LINES,
            'Informe a quantidade recebida de ao menos um produto.',
        );
    }

    public static function unknownLine(int $itemId): self
    {
        return new self(
            "Line [{$itemId}] does not belong to this purchase order.",
            self::FIELD_LINES,
            'Um dos itens não pertence a este pedido. Recarregue a página e tente de novo.',
        );
    }

    public static function invalidReceiptKey(): self
    {
        return new self(
            'A receipt needs a UUID idempotency key.',
            self::FIELD_LINES,
            'Não foi possível registrar o recebimento. Recarregue a página e tente de novo.',
        );
    }
}
