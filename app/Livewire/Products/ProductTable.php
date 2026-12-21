<?php

namespace App\Livewire\Products;

use App\Actions\Catalog\DeleteProduct;
use App\Actions\Catalog\ProductInUse;
use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Product list with search (name or SKU), a trash view and delete/restore actions.
 * Every action re-checks the ProductPolicy; ids of other companies answer 404.
 */
class ProductTable extends Component
{
    use WithPagination;

    public const PER_PAGE = 15;

    #[Url(as: 'busca', except: '')]
    public string $search = '';

    #[Url(as: 'lixeira', except: false)]
    public bool $trashed = false;

    public function mount(): void
    {
        Gate::authorize('viewAny', Product::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'trashed'], true)) {
            $this->resetPage();
            $this->resetErrorBag('delete');
        }
    }

    public function delete(int $productId, DeleteProduct $delete): void
    {
        $product = Product::query()->find($productId) ?? abort(404);

        Gate::authorize('delete', $product);

        $this->resetErrorBag('delete');

        try {
            $delete->handle($product);
        } catch (ProductInUse $exception) {
            $this->addError('delete', $exception->userMessage);
        }
    }

    public function restore(int $productId): void
    {
        $product = Product::onlyTrashed()->find($productId) ?? abort(404);

        Gate::authorize('restore', $product);

        $product->restore();
    }

    public function render(): View
    {
        return view('livewire.products.product-table', [
            'products' => $this->products(),
            'canManage' => Gate::allows('create', Product::class),
        ]);
    }

    /**
     * @return LengthAwarePaginator<int, Product>
     */
    private function products(): LengthAwarePaginator
    {
        return Product::query()
            ->when($this->trashed, fn ($query) => $query->onlyTrashed())
            ->search($this->search)
            ->withCount('suppliers')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(self::PER_PAGE);
    }
}
