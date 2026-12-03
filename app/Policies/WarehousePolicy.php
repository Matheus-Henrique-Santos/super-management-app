<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Warehouse;

/**
 * Everyone in the company works with the warehouses (operators move stock in them);
 * only owners and managers register or rename them. Warehouses are never deleted:
 * the stock ledger points at them.
 */
class WarehousePolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->role->canManagePurchasing();
    }

    public function update(User $user, Warehouse $warehouse): bool
    {
        return $user->role->canManagePurchasing() && $warehouse->tenant_id === $user->tenant_id;
    }
}
