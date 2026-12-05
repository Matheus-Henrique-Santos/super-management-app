<?php

namespace App\Enums;

/**
 * What a user may do inside their company. Roles are per tenant: a user belongs
 * to exactly one company, so the role lives on the user row.
 */
enum TenantRole: string
{
    /** Runs the account: manages the team and everything below. */
    case Owner = 'owner';

    /** Runs purchasing and stock; can see the team but not change it. */
    case Manager = 'manager';

    /** Day-to-day operation: stock movements and receiving goods. */
    case Operator = 'operator';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Proprietário',
            self::Manager => 'Gestor',
            self::Operator => 'Operador',
        };
    }

    public function canViewTeam(): bool
    {
        return $this !== self::Operator;
    }

    public function canManageTeam(): bool
    {
        return $this === self::Owner;
    }

    /** Registers suppliers and products and places purchase orders. */
    public function canManagePurchasing(): bool
    {
        return $this !== self::Operator;
    }

    /**
     * Corrects balances after a physical count. Receipts, issues and transfers are
     * everyday work open to every role; rewriting a balance is not.
     */
    public function canAdjustStock(): bool
    {
        return $this !== self::Operator;
    }

    /** Reads the company's activity log: who changed what, and when. */
    public function canViewAuditLog(): bool
    {
        return $this === self::Owner;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $role) {
            $options[$role->value] = $role->label();
        }

        return $options;
    }
}
