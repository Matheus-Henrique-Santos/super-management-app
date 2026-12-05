<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\SupplierResource;
use App\Models\Supplier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

class SupplierController extends ApiController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Supplier::class);

        $suppliers = Supplier::query()
            ->search($request->string('search')->toString())
            ->orderBy('name')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return SupplierResource::collection($suppliers);
    }

    public function show(Supplier $supplier): SupplierResource
    {
        Gate::authorize('viewAny', Supplier::class);

        return new SupplierResource($supplier);
    }
}
