<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * Warehouse list (with how much stock each one holds) and the pages that host the editor.
 */
class WarehouseController extends Controller
{
    public function index(): View
    {
        $warehouses = Warehouse::query()
            ->withCount(['stockLevels as stocked_products_count' => fn ($query) => $query->where('quantity', '>', 0)])
            ->withSum('stockLevels as units_in_stock', 'quantity')
            ->orderBy('code')
            ->get();

        return view('warehouses.index', [
            'warehouses' => $warehouses,
            'canManage' => Gate::allows('create', Warehouse::class),
        ]);
    }

    public function create(): View
    {
        return view('warehouses.create');
    }

    public function edit(Warehouse $warehouse): View
    {
        return view('warehouses.edit', ['warehouse' => $warehouse]);
    }
}
