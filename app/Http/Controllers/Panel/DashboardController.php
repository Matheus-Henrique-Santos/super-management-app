<?php

namespace App\Http\Controllers\Panel;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Tenancy\CurrentTenant;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    public function __invoke(CurrentTenant $currentTenant): View
    {
        $tenant = $currentTenant->get();

        if ($tenant === null) {
            abort(403);
        }

        return view('panel.dashboard', [
            'tenant' => $tenant,
            'teamSize' => $tenant->users()->count(),
            'supplierCount' => Supplier::query()->count(),
            'productCount' => Product::query()->count(),
            'warehouseCount' => Warehouse::query()->count(),
            'openOrderCount' => PurchaseOrder::query()->open()->count(),
        ]);
    }
}
