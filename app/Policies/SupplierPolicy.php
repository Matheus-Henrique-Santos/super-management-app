<?php

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;

/**
 * Everyone in the company can look suppliers up (operators receive goods from them);
 * only owners and managers, who run purchasing, can change the register.
 *
 * Cross-tenant access never reaches the policy: the tenant scope turns it into a 404.
 */
class SupplierPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->role->canManagePurchasing();
    }

    public function update(User $user, Supplier $supplier): bool
    {
        return $user->role->canManagePurchasing() && $supplier->tenant_id === $user->tenant_id;
    }

    public function delete(User $user, Supplier $supplier): bool
    {
        return $this->update($user, $supplier);
    }

    public function restore(User $user, Supplier $supplier): bool
    {
        return $this->update($user, $supplier);
    }
}
