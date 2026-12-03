<?php

namespace App\Livewire\Suppliers;

use App\Enums\BrazilianState;
use App\Livewire\Forms\SupplierForm;
use App\Models\Supplier;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * Create/edit screen. Authorization runs on mount and again on save, because
 * Livewire actions are separate requests that skip the route middleware.
 */
class SupplierEditor extends Component
{
    public SupplierForm $form;

    public function mount(?Supplier $supplier = null): void
    {
        if ($supplier?->exists) {
            Gate::authorize('update', $supplier);
            $this->form->setSupplier($supplier);

            return;
        }

        Gate::authorize('create', Supplier::class);
    }

    public function save(): void
    {
        $existing = $this->form->supplier;

        $existing !== null
            ? Gate::authorize('update', $existing)
            : Gate::authorize('create', Supplier::class);

        $supplier = $this->form->persist();

        session()->flash('status', $existing !== null
            ? "Fornecedor \"{$supplier->displayName()}\" atualizado."
            : "Fornecedor \"{$supplier->displayName()}\" cadastrado.");

        $this->redirectRoute('suppliers.index');
    }

    public function render(): View
    {
        return view('livewire.suppliers.supplier-editor', [
            'states' => BrazilianState::options(),
        ]);
    }
}
