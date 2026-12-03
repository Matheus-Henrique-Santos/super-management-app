<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

/**
 * Hosts the reorder board. Route middleware authorizes the page; the component
 * authorizes again before generating a draft.
 */
class ReplenishmentController extends Controller
{
    public function __invoke(): View
    {
        return view('replenishment.index');
    }
}
