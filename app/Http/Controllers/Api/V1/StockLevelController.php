<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\StockLevelResource;
use App\Models\StockLevel;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Balances per product and warehouse, read from the ledger's cache (stock_levels).
 */
class StockLevelController extends ApiController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Warehouse::class);

        $filters = $request->validate([
            'warehouse_id' => ['nullable', 'integer', 'min:1'],
            'product_id' => ['nullable', 'integer', 'min:1'],
            'below_minimum' => ['nullable', 'boolean'],
        ]);

        $levels = StockLevel::query()
            ->with(['product', 'warehouse'])
            ->when($filters['warehouse_id'] ?? null, fn ($query, $id) => $query->where('warehouse_id', $id))
            ->when($filters['product_id'] ?? null, fn ($query, $id) => $query->where('product_id', $id))
            ->when($request->boolean('below_minimum'), fn ($query) => $query->whereHas(
                'product',
                fn ($product) => $product->whereColumn('products.min_stock', '>', 'stock_levels.quantity'),
            ))
            ->orderBy('warehouse_id')
            ->orderBy('product_id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return StockLevelResource::collection($levels);
    }
}
