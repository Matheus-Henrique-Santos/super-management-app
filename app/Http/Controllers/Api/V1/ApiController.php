<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * Shared conventions of API v1: pages of 25 by default, at most 100.
 */
abstract class ApiController extends Controller
{
    protected const DEFAULT_PER_PAGE = 25;

    protected const MAX_PER_PAGE = 100;

    protected function perPage(Request $request): int
    {
        return max(1, min(self::MAX_PER_PAGE, $request->integer('per_page', self::DEFAULT_PER_PAGE)));
    }
}
