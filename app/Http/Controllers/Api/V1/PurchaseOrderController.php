<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Enums\PurchaseOrderStatus;
use App\Http\Requests\Api\StorePurchaseOrderRequest;
use App\Http\Resources\V1\PurchaseOrderResource;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PurchaseOrderController extends ApiController
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', PurchaseOrder::class);

        $filters = $request->validate([
            'status' => ['nullable', Rule::enum(PurchaseOrderStatus::class)],
        ]);

        $orders = PurchaseOrder::query()
            ->with(['supplier', 'warehouse', 'items.product'])
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->orderByDesc('number')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return PurchaseOrderResource::collection($orders);
    }

    public function show(PurchaseOrder $purchaseOrder): PurchaseOrderResource
    {
        Gate::authorize('view', $purchaseOrder);

        return new PurchaseOrderResource($purchaseOrder->load(['supplier', 'warehouse', 'items.product']));
    }

    /**
     * Creates a draft. Sending it to the supplier stays a human decision, in the app.
     */
    public function store(StorePurchaseOrderRequest $request, CreatePurchaseOrder $create): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var list<array{product_id: int|string, quantity: int|string, unit_cost_cents?: int|string|null}> $items */
        $items = $request->validated('items');

        // validated() rebuilds the array rule by rule, so line keys may come back out of order.
        ksort($items);

        $products = Product::query()->whereKey(array_column($items, 'product_id'))->get()->keyBy('id');

        $lines = array_map(fn (array $item): array => [
            'product' => $products->get((int) $item['product_id']) ?? abort(404),
            'quantity' => (int) $item['quantity'],
            'unit_cost' => isset($item['unit_cost_cents']) ? Money::fromCents((int) $item['unit_cost_cents']) : null,
        ], $items);

        $expectedOn = $request->validated('expected_on');
        $notes = $request->validated('notes');

        $order = $create->handle(
            Supplier::query()->findOrFail($request->integer('supplier_id')),
            Warehouse::query()->findOrFail($request->integer('warehouse_id')),
            $lines,
            $user,
            is_string($notes) ? $notes : null,
            is_string($expectedOn) ? Carbon::parse($expectedOn) : null,
        );

        return (new PurchaseOrderResource($order->load(['supplier', 'warehouse', 'items.product'])))
            ->response()
            ->setStatusCode(201)
            ->header('Location', route('api.v1.purchase-orders.show', $order));
    }
}
