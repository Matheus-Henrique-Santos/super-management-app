<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

/**
 * Everyone in the company can look products up (operators count and receive them);
 * only owners and managers, who run purchasing, can change the catalog.
 *
 * Cross-tenant access never reaches the policy: the tenant scope turns it into a 404.
 */
class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->role->canManagePurchasing();
    }

    /** Bulk create/update from a CSV: same people who maintain the catalog by hand. */
    public function import(User $user): bool
    {
        return $user->role->canManagePurchasing();
    }

    public function update(User $user, Product $product): bool
    {
        return $user->role->canManagePurchasing() && $product->tenant_id === $user->tenant_id;
    }

    public function delete(User $user, Product $product): bool
    {
        return $this->update($user, $product);
    }

    public function restore(User $user, Product $product): bool
    {
        return $this->update($user, $product);
    }
}
