<?php

namespace App\Livewire\Replenishment;

use App\Actions\Purchasing\DraftReorderPurchaseOrder;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Purchasing\Exceptions\InvalidPurchaseOrder;
use App\Purchasing\Exceptions\NothingToReorder;
use App\Purchasing\Replenishment\ReorderPlanner;
use App\Purchasing\Replenishment\ReorderSuggestion;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * What to buy now: the reorder suggestions grouped by warehouse and supplier, one
 * group per purchase order that would be generated. Everyone sees the shortages;
 * generating the draft needs permission to create purchase orders.
 */
class ReorderBoard extends Component
{
    #[Url(as: 'filial', except: 0)]
    public int $warehouseId = 0;

    public function mount(): void
    {
        Gate::authorize('viewAny', PurchaseOrder::class);
    }

    public function draft(int $warehouseId, int $supplierId, DraftReorderPurchaseOrder $draft): void
    {
        Gate::authorize('create', PurchaseOrder::class);

        // Scoped queries: ids from another company are simply not found (404).
        $warehouse = Warehouse::query()->findOrFail($warehouseId);
        $supplier = Supplier::query()->findOrFail($supplierId);

        try {
            $order = $draft->handle($warehouse, $supplier, $this->user());
        } catch (NothingToReorder) {
            session()->flash('error', 'Esses itens já foram pedidos ou não estão mais abaixo do mínimo. A lista foi atualizada.');

            return;
        } catch (InvalidPurchaseOrder $exception) {
            session()->flash('error', $exception->userMessage);

            return;
        }

        session()->flash('status', "Pedido {$order->code()} criado como rascunho. Revise e envie ao fornecedor.");

        $this->redirectRoute('purchase-orders.show', ['purchaseOrder' => $order]);
    }

    public function render(ReorderPlanner $planner, CurrentTenant $currentTenant): View
    {
        $tenant = $currentTenant->get() ?? abort(403);
        $warehouse = $this->warehouseId !== 0 ? Warehouse::query()->find($this->warehouseId) : null;

        $groups = $planner->suggest($tenant, $warehouse)
            ->groupBy(fn (ReorderSuggestion $suggestion): string => $suggestion->orderKey())
            ->map(fn ($items) => [
                'warehouse' => $items->first()->warehouse,
                'supplier' => $items->first()->supplier,
                'items' => $items,
                'total' => $items->reduce(
                    fn (Money $sum, ReorderSuggestion $s): Money => $s->total() !== null ? $sum->add($s->total()) : $sum,
                    Money::zero(),
                ),
            ])
            ->values();

        return view('livewire.replenishment.reorder-board', [
            'groups' => $groups,
            'warehouses' => Warehouse::query()->orderBy('code')->get(['id', 'code', 'name']),
            'pendingDrafts' => PurchaseOrder::query()->draft()
                ->when($warehouse !== null, fn ($query) => $query->where('warehouse_id', $warehouse?->id))
                ->count(),
            'canDraft' => Gate::allows('create', PurchaseOrder::class),
        ]);
    }

    private function user(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }
}
