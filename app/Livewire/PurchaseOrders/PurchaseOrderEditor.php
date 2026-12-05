<?php

namespace App\Livewire\PurchaseOrders;

use App\Livewire\Forms\PurchaseOrderForm;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Purchasing\Exceptions\InvalidPurchaseOrder;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * Builds a new purchase order as a draft. Picking a supplier shows the cost
 * registered for each product, which is used when the cost field is left blank.
 */
class PurchaseOrderEditor extends Component
{
    public PurchaseOrderForm $form;

    public function mount(): void
    {
        Gate::authorize('create', PurchaseOrder::class);
    }

    public function addLine(): void
    {
        $this->form->addLine();
    }

    public function removeLine(int $index): void
    {
        $this->form->removeLine($index);
    }

    public function save(): void
    {
        Gate::authorize('create', PurchaseOrder::class);

        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        try {
            $order = $this->form->persist($user);
        } catch (InvalidPurchaseOrder $exception) {
            // Something changed after validation (e.g. a colleague deleted a product): a field error, not a 500.
            $this->addError(
                $exception->field === InvalidPurchaseOrder::FIELD_SUPPLIER ? 'form.supplierId' : 'form.lines',
                $exception->userMessage,
            );

            return;
        }

        session()->flash('status', "Pedido {$order->code()} criado como rascunho. Confira e envie ao fornecedor.");

        $this->redirectRoute('purchase-orders.show', ['purchaseOrder' => $order->id]);
    }

    public function render(): View
    {
        return view('livewire.purchase-orders.purchase-order-editor', [
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name', 'trade_name']),
            'warehouses' => Warehouse::query()->orderBy('code')->get(),
            'products' => Product::query()->orderBy('name')->get(['id', 'sku', 'name', 'unit']),
            'supplierCosts' => $this->supplierCosts(),
            'maxLines' => PurchaseOrderForm::MAX_LINES,
        ]);
    }

    /**
     * Registered cost (in cents) per product id for the selected supplier.
     *
     * @return array<int|string, int>
     */
    private function supplierCosts(): array
    {
        $supplierId = (int) $this->form->supplierId;

        if ($supplierId <= 0 || ! Supplier::query()->whereKey($supplierId)->exists()) {
            return [];
        }

        return DB::table('product_supplier')
            ->where('supplier_id', $supplierId)
            ->pluck('cost_cents', 'product_id')
            ->map(fn (mixed $cents): int => (int) $cents)
            ->all();
    }
}
