<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Contracts\View\View;

/**
 * Pages that host the product Livewire components. Route middleware authorizes
 * the page; the components authorize again on every action.
 */
class ProductController extends Controller
{
    public function index(): View
    {
        return view('products.index');
    }

    public function create(): View
    {
        return view('products.create');
    }

    public function import(): View
    {
        return view('products.import');
    }

    public function edit(Product $product): View
    {
        return view('products.edit', ['product' => $product]);
    }
}
