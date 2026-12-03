<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * Hosts the stock board (balances per warehouse and the movement form).
 */
class StockController extends Controller
{
    public function __invoke(): View
    {
        return view('stock.index');
    }
}
