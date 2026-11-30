<?php

namespace App\Http\Controllers\Site;

use App\Enums\ContactReason;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

class PageController extends Controller
{
    public function home(): View
    {
        return view('site.principal', ['reasons' => ContactReason::cases()]);
    }

    public function about(): View
    {
        return view('site.sobre-nos');
    }
}
