<?php

namespace App\Livewire\Warehouses;

use App\Enums\BrazilianState;
use App\Livewire\Forms\WarehouseForm;
use App\Models\Warehouse;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * Create/edit screen. Authorization runs on mount and again on save.
 */
class WarehouseEditor extends Component
{
    public WarehouseForm $form;

    public function mount(?Warehouse $warehouse = null): void
    {
        if ($warehouse?->exists) {
            Gate::authorize('update', $warehouse);
            $this->form->setWarehouse($warehouse);

            return;
        }

        Gate::authorize('create', Warehouse::class);
    }

    public function save(): void
    {
        $existing = $this->form->warehouse;

        $existing !== null
            ? Gate::authorize('update', $existing)
            : Gate::authorize('create', Warehouse::class);

        $warehouse = $this->form->persist();

        session()->flash('status', $existing !== null
            ? "Filial {$warehouse->code} atualizada."
            : "Filial {$warehouse->code} cadastrada.");

        $this->redirectRoute('warehouses.index');
    }

    public function render(): View
    {
        return view('livewire.warehouses.warehouse-editor', [
            'states' => BrazilianState::options(),
        ]);
    }
}
