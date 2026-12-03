<?php

namespace App\Actions\Purchasing;

use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Purchasing\Exceptions\InvalidPurchaseOrder;
use App\Purchasing\Exceptions\NothingToReorder;
use App\Purchasing\Replenishment\ReorderPlanner;
use App\Purchasing\Replenishment\ReorderSuggestion;
use Illuminate\Support\Facades\DB;

/**
 * Turns the current reorder suggestions of one warehouse and one supplier into a
 * draft purchase order, at the supplier's registered costs.
 *
 * The suggestions are recalculated with the company row locked (the same lock
 * CreatePurchaseOrder takes to number orders), so two people clicking "generate"
 * at the same time get one draft: the second one sees the first draft as stock
 * already on its way and finds nothing left to order.
 */
final class DraftReorderPurchaseOrder
{
    public function __construct(
        private readonly ReorderPlanner $planner,
        private readonly CreatePurchaseOrder $createOrder,
    ) {}

    public function handle(Warehouse $warehouse, Supplier $supplier, ?User $user = null): PurchaseOrder
    {
        $tenantId = $warehouse->tenant_id;

        if ($supplier->tenant_id !== $tenantId || ($user !== null && $user->tenant_id !== $tenantId)) {
            throw InvalidPurchaseOrder::tenantMismatch();
        }

        return DB::transaction(function () use ($tenantId, $warehouse, $supplier, $user): PurchaseOrder {
            $tenant = Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

            $lines = $this->planner->suggest($tenant, $warehouse)
                ->filter(fn (ReorderSuggestion $suggestion): bool => $suggestion->supplier?->id === $supplier->id)
                ->map(fn (ReorderSuggestion $suggestion): array => [
                    'product' => $suggestion->product,
                    'quantity' => $suggestion->quantity,
                    'unit_cost' => $suggestion->unitCost,
                ])
                ->values()
                ->all();

            if ($lines === []) {
                throw NothingToReorder::for($warehouse, $supplier);
            }

            return $this->createOrder->handle(
                $supplier,
                $warehouse,
                $lines,
                $user,
                'Gerado pela reposição: produtos abaixo do estoque mínimo.',
            );
        });
    }
}
