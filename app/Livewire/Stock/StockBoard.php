<?php

namespace App\Livewire\Stock;

use App\Enums\StockOperation;
use App\Inventory\Exceptions\InsufficientStock;
use App\Inventory\StockLedger;
use App\Livewire\Forms\StockMovementForm;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Stock of one warehouse: balance of every product (flagging those below the
 * minimum), its movements (newest first, optionally of one product) and the form to
 * record a new one.
 *
 * Every role records receipts, issues and transfers; adjustments need the
 * `adjust-stock` gate. All checks run again on each action.
 */
class StockBoard extends Component
{
    use WithPagination;

    public const PER_PAGE = 15;

    public const MOVEMENTS_PER_PAGE = 10;

    /** The movements have their own page in the URL, apart from the balances. */
    public const MOVEMENTS_PAGE = 'movimentos';

    #[Url(as: 'filial', except: 0)]
    public int $warehouseId = 0;

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    /** Product id, or empty for the movements of every product. */
    #[Url(as: 'produto', except: '')]
    public string $movementProduct = '';

    public StockMovementForm $form;

    public function mount(): void
    {
        Gate::authorize('viewAny', Warehouse::class);

        if ($this->warehouseId === 0 || ! Warehouse::query()->whereKey($this->warehouseId)->exists()) {
            $this->warehouseId = (int) Warehouse::query()->orderBy('code')->value('id');
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'warehouseId'], true)) {
            $this->resetPage();
        }

        if (in_array($property, ['movementProduct', 'warehouseId'], true)) {
            $this->resetPage(self::MOVEMENTS_PAGE);
        }
    }

    /** Back to every product, in the balance and in the movements, from their first page. */
    public function clearFilters(): void
    {
        $this->reset('search', 'movementProduct');
        $this->resetPage();
        $this->resetPage(self::MOVEMENTS_PAGE);

        // The button goes away with the filters: the focus stays on the search, not on the page.
        $this->js("document.getElementById('stock-search')?.focus()");
    }

    public function record(StockLedger $ledger): void
    {
        Gate::authorize('viewAny', Warehouse::class);

        $warehouse = $this->warehouse() ?? abort(404);

        $this->form->sourceWarehouseId = $warehouse->id;
        $this->form->validate();

        $operation = $this->form->operation();

        if ($operation === StockOperation::Adjustment) {
            Gate::authorize('adjust-stock');
        }

        $product = $this->form->product();
        $quantity = $this->form->quantity();
        $reason = $this->form->reason;
        $user = $this->user();

        try {
            $recorded = match ($operation) {
                StockOperation::Receipt => $ledger->receive($product, $warehouse, $quantity, $reason, $user),
                StockOperation::Issue => $ledger->issue($product, $warehouse, $quantity, $reason, $user),
                StockOperation::Transfer => $ledger->transfer($product, $warehouse, $this->form->targetWarehouse(), $quantity, $reason, $user),
                StockOperation::Adjustment => $ledger->adjust($product, $warehouse, $quantity, $reason, $user),
            };
        } catch (InsufficientStock $exception) {
            $this->addError('form.quantity', "Saldo insuficiente: há {$exception->available} {$product->unit->value} de {$product->name} em {$warehouse->code}.");

            return;
        }

        $this->form->clearAfterSave();
        $this->resetPage(self::MOVEMENTS_PAGE);

        session()->flash('stock-status', $recorded === null
            ? "A contagem de {$product->name} confere com o saldo; nada foi registrado."
            : "{$operation->label()} de {$product->name} registrada.");
    }

    public function render(): View
    {
        $warehouse = $this->warehouse();

        return view('livewire.stock.stock-board', [
            'warehouses' => Warehouse::query()->orderBy('code')->get(),
            'warehouse' => $warehouse,
            'products' => $this->products($warehouse),
            'movements' => $this->movements($warehouse),
            'movementProducts' => Product::withTrashed()->has('stockLevels')->orderBy('name')->get(['id', 'sku', 'name', 'deleted_at']),
            'operations' => $this->allowedOperations(),
            'formProducts' => Product::query()->orderBy('name')->get(['id', 'sku', 'name', 'unit']),
        ]);
    }

    private function warehouse(): ?Warehouse
    {
        return $this->warehouseId > 0 ? Warehouse::query()->find($this->warehouseId) : null;
    }

    private function user(): User
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }

    /**
     * @return array<string, string>
     */
    private function allowedOperations(): array
    {
        $operations = StockOperation::options();

        if (Gate::denies('adjust-stock')) {
            unset($operations[StockOperation::Adjustment->value]);
        }

        return $operations;
    }

    /**
     * Products with their balance in the warehouse (0 when never stocked there).
     *
     * @return LengthAwarePaginator<int, Product>|null
     */
    private function products(?Warehouse $warehouse): ?LengthAwarePaginator
    {
        if ($warehouse === null) {
            return null;
        }

        return Product::query()
            ->search($this->search)
            ->addSelect(['balance' => StockLevel::query()
                ->select('quantity')
                ->whereColumn('stock_levels.product_id', 'products.id')
                ->where('stock_levels.warehouse_id', $warehouse->id)
                ->limit(1),
            ])
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE);
    }

    /**
     * @return LengthAwarePaginator<int, StockMovement>|null
     */
    private function movements(?Warehouse $warehouse): ?LengthAwarePaginator
    {
        if ($warehouse === null) {
            return null;
        }

        return StockMovement::query()
            ->with(['product', 'user'])
            ->where('warehouse_id', $warehouse->id)
            ->when(ctype_digit($this->movementProduct), fn ($query) => $query->where('product_id', (int) $this->movementProduct))
            ->latest('id')
            ->paginate(self::MOVEMENTS_PER_PAGE, pageName: self::MOVEMENTS_PAGE);
    }
}
