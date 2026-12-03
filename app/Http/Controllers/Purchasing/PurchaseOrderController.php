<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\PurchaseOrder;
use Illuminate\Contracts\View\View;

/**
 * Pages that host the purchase order Livewire components. Route middleware
 * authorizes the page; the components authorize again on every action.
 */
class PurchaseOrderController extends Controller
{
    public function index(): View
    {
        return view('purchase-orders.index');
    }

    public function create(): View
    {
        return view('purchase-orders.create');
    }

    public function show(PurchaseOrder $purchaseOrder): View
    {
        return view('purchase-orders.show', ['order' => $purchaseOrder]);
    }
}
