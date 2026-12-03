<?php

namespace App\Livewire\Suppliers;

use App\Models\Supplier;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Supplier list with search (name, trade name or CNPJ), a trash view and
 * delete/restore actions. Every action re-checks the SupplierPolicy; ids of
 * other companies are invisible to the tenant scope and answer 404.
 */
class SupplierTable extends Component
{
    use WithPagination;

    public const PER_PAGE = 15;

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    #[Url(as: 'lixeira', except: false)]
    public bool $trashed = false;

    public function mount(): void
    {
        Gate::authorize('viewAny', Supplier::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'trashed'], true)) {
            $this->resetPage();
        }
    }

    public function delete(int $supplierId): void
    {
        $supplier = Supplier::query()->find($supplierId) ?? abort(404);

        Gate::authorize('delete', $supplier);

        $supplier->delete();
    }

    public function restore(int $supplierId): void
    {
        $supplier = Supplier::onlyTrashed()->find($supplierId) ?? abort(404);

        Gate::authorize('restore', $supplier);

        $supplier->restore();
    }

    public function render(): View
    {
        return view('livewire.suppliers.supplier-table', [
            'suppliers' => $this->suppliers(),
            'canManage' => Gate::allows('create', Supplier::class),
        ]);
    }

    /**
     * @return LengthAwarePaginator<int, Supplier>
     */
    private function suppliers(): LengthAwarePaginator
    {
        return Supplier::query()
            ->when($this->trashed, fn ($query) => $query->onlyTrashed())
            ->search($this->search)
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE);
    }
}
