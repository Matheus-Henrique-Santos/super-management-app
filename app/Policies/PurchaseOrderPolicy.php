<?php

namespace App\Policies;

use App\Models\PurchaseOrder;
use App\Models\User;

/**
 * Owners and managers run purchasing: they create, send and cancel orders.
 * Everyone, operators included, sees orders and registers deliveries — receiving
 * goods at the door is everyday operation.
 *
 * The status rules (what can be sent, cancelled or received) live in the domain;
 * the policy only answers "who".
 */
class PurchaseOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, PurchaseOrder $order): bool
    {
        return $order->tenant_id === $user->tenant_id;
    }

    public function create(User $user): bool
    {
        return $user->role->canManagePurchasing();
    }

    public function submit(User $user, PurchaseOrder $order): bool
    {
        return $user->role->canManagePurchasing() && $this->view($user, $order);
    }

    public function cancel(User $user, PurchaseOrder $order): bool
    {
        return $this->submit($user, $order);
    }

    public function receive(User $user, PurchaseOrder $order): bool
    {
        return $this->view($user, $order);
    }
}
