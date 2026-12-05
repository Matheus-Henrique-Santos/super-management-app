<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\WarehouseResource;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class WarehouseController extends ApiController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Warehouse::class);

        return WarehouseResource::collection(
            Warehouse::query()->orderBy('code')->paginate($this->perPage($request))->withQueryString(),
        );
    }
}
