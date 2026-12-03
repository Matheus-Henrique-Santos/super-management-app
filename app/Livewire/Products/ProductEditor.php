<?php

namespace App\Livewire\Products;

use App\Enums\ProductUnit;
use App\Livewire\Forms\ProductForm;
use App\Models\Product;
use App\Models\Supplier;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * Create/edit screen, with the list of suppliers that sell the product. Authorization
 * runs on mount and again on save, because Livewire actions skip the route middleware.
 */
class ProductEditor extends Component
{
    public ProductForm $form;

    public function mount(?Product $product = null): void
    {
        if ($product?->exists) {
            Gate::authorize('update', $product);
            $this->form->setProduct($product);

            return;
        }

        Gate::authorize('create', Product::class);
    }

    public function addSupplierLink(): void
    {
        $this->form->addSupplierLink();
    }

    public function removeSupplierLink(int $index): void
    {
        $this->form->removeSupplierLink($index);
    }

    public function save(): void
    {
        $existing = $this->form->product;

        $existing !== null
            ? Gate::authorize('update', $existing)
            : Gate::authorize('create', Product::class);

        $product = $this->form->persist();

        session()->flash('status', $existing !== null
            ? "Produto \"{$product->name}\" atualizado."
            : "Produto \"{$product->name}\" cadastrado.");

        $this->redirectRoute('products.index');
    }

    public function render(): View
    {
        return view('livewire.products.product-editor', [
            'units' => ProductUnit::options(),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name', 'trade_name']),
            'maxSuppliers' => ProductForm::MAX_SUPPLIERS,
        ]);
    }
}
