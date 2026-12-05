<?php

namespace App\Enums;

use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Kinds of record kept in the activity log. Stored as a stable key instead of the
 * PHP class name, so renaming or moving a model never orphans its history.
 */
enum AuditSubject: string
{
    case Supplier = 'supplier';
    case Product = 'product';
    case PurchaseOrder = 'purchase_order';
    case Warehouse = 'warehouse';
    case Member = 'member';

    public static function of(Model $model): self
    {
        return match ($model::class) {
            Supplier::class => self::Supplier,
            Product::class => self::Product,
            PurchaseOrder::class => self::PurchaseOrder,
            Warehouse::class => self::Warehouse,
            User::class => self::Member,
            default => throw new InvalidArgumentException('['.$model::class.'] is not an audited model.'),
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Supplier => 'Fornecedor',
            self::Product => 'Produto',
            self::PurchaseOrder => 'Pedido de compra',
            self::Warehouse => 'Filial',
            self::Member => 'Membro da equipe',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $subject) {
            $options[$subject->value] = $subject->label();
        }

        return $options;
    }
}
