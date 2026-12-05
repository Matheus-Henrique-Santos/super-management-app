<?php

namespace App\Http\Controllers\Audit;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

class ActivityLogController extends Controller
{
    public function __invoke(): View
    {
        return view('audit.index');
    }
}
