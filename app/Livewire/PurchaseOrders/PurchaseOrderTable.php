<?php

namespace App\Livewire\PurchaseOrders;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Purchase orders of the company, newest first, filtered by status. Defaults to
 * the open ones (sent and partially received): what the team is waiting for.
 */
class PurchaseOrderTable extends Component
{
    use WithPagination;

    public const PER_PAGE = 15;

    /** "abertos", "todos" or a PurchaseOrderStatus value. */
    #[Url(as: 'situacao', except: 'abertos')]
    public string $status = 'abertos';

    public function mount(): void
    {
        Gate::authorize('viewAny', PurchaseOrder::class);
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        return view('livewire.purchase-orders.purchase-order-table', [
            'orders' => $this->orders(),
            'statuses' => PurchaseOrderStatus::options(),
            // Looking at the drafts already, or at everything: no need to point at them.
            'pendingDrafts' => $this->status === 'abertos' ? PurchaseOrder::query()->draft()->count() : 0,
            'canCreate' => Gate::allows('create', PurchaseOrder::class),
        ]);
    }

    /**
     * @return LengthAwarePaginator<int, PurchaseOrder>
     */
    private function orders(): LengthAwarePaginator
    {
        $status = PurchaseOrderStatus::tryFrom($this->status);

        return PurchaseOrder::query()
            ->with(['supplier', 'warehouse'])
            ->addSelect(['total_cents' => PurchaseOrderItem::query()
                ->selectRaw('coalesce(sum(quantity * unit_cost_cents), 0)')
                ->whereColumn('purchase_order_items.purchase_order_id', 'purchase_orders.id'),
            ])
            ->when($this->status === 'abertos', fn ($query) => $query->open())
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->orderByDesc('number')
            ->paginate(self::PER_PAGE);
    }
}
