<?php

namespace App\Actions\Purchasing;

use App\Enums\PurchaseOrderStatus;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Purchasing\Exceptions\InvalidPurchaseOrder;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Creates a draft purchase order with its lines.
 *
 * A line without an explicit cost takes the cost registered for that product with
 * the supplier (product_supplier); the cost is copied, so later changes to the
 * supplier terms do not rewrite orders already placed.
 *
 * Numbers are sequential per company. The tenant row is locked while the next
 * number is taken, so concurrent orders queue instead of colliding on the
 * (tenant_id, number) unique index.
 */
final class CreatePurchaseOrder
{
    /**
     * @param  list<array{product: Product, quantity: int, unit_cost?: Money|null}>  $lines
     */
    public function handle(
        Supplier $supplier,
        Warehouse $warehouse,
        array $lines,
        ?User $user = null,
        ?string $notes = null,
        ?CarbonInterface $expectedOn = null,
    ): PurchaseOrder {
        $tenantId = $supplier->tenant_id;

        if ($warehouse->tenant_id !== $tenantId || ($user !== null && $user->tenant_id !== $tenantId)) {
            throw InvalidPurchaseOrder::tenantMismatch();
        }

        if ($supplier->trashed()) {
            throw InvalidPurchaseOrder::supplierUnavailable();
        }

        $rows = $this->resolveLines($supplier, $lines);
        $notes = $notes !== null && trim($notes) !== '' ? trim($notes) : null;

        return DB::transaction(function () use ($tenantId, $supplier, $warehouse, $rows, $user, $notes, $expectedOn): PurchaseOrder {
            Tenant::query()->whereKey($tenantId)->lockForUpdate()->firstOrFail();

            $number = (int) PurchaseOrder::withoutTenancy()->where('tenant_id', $tenantId)->max('number') + 1;

            $order = new PurchaseOrder;
            $order->forceFill([
                'tenant_id' => $tenantId,
                'number' => $number,
                'supplier_id' => $supplier->id,
                'warehouse_id' => $warehouse->id,
                'created_by' => $user?->id,
                'status' => PurchaseOrderStatus::Draft,
                'notes' => $notes,
                'expected_on' => $expectedOn?->toDateString(),
            ])->save();

            foreach ($rows as $row) {
                (new PurchaseOrderItem)->forceFill([
                    'tenant_id' => $tenantId,
                    'purchase_order_id' => $order->id,
                    ...$row,
                ])->save();
            }

            return $order;
        });
    }

    /**
     * Validates every line and settles its unit cost before anything is written.
     *
     * @param  list<array{product: Product, quantity: int, unit_cost?: Money|null}>  $lines
     * @return list<array{product_id: int, quantity: int, unit_cost_cents: int}>
     */
    private function resolveLines(Supplier $supplier, array $lines): array
    {
        if ($lines === []) {
            throw InvalidPurchaseOrder::noLines();
        }

        $seen = [];

        foreach ($lines as $line) {
            $product = $line['product'];

            if ($product->tenant_id !== $supplier->tenant_id) {
                throw InvalidPurchaseOrder::tenantMismatch();
            }

            if ($product->trashed()) {
                throw InvalidPurchaseOrder::productUnavailable($product);
            }

            if ($line['quantity'] <= 0) {
                throw InvalidPurchaseOrder::quantityMustBePositive($line['quantity']);
            }

            if (isset($seen[$product->id])) {
                throw InvalidPurchaseOrder::duplicateProduct($product);
            }

            $seen[$product->id] = true;
        }

        $registeredCosts = DB::table('product_supplier')
            ->where('supplier_id', $supplier->id)
            ->whereIn('product_id', array_keys($seen))
            ->pluck('cost_cents', 'product_id');

        $rows = [];
        $totalCents = 0;

        foreach ($lines as $line) {
            $product = $line['product'];
            $cost = $line['unit_cost'] ?? null;
            $registered = $registeredCosts->get($product->id);

            $costCents = match (true) {
                $cost !== null => $cost->cents,
                $registered !== null => (int) $registered,
                default => throw InvalidPurchaseOrder::missingCost($product),
            };

            // Compared by division: the product itself could overflow an integer.
            if ($costCents > 0 && $line['quantity'] > intdiv(Money::MAX_CENTS - $totalCents, $costCents)) {
                throw InvalidPurchaseOrder::totalTooLarge($product);
            }

            $totalCents += $costCents * $line['quantity'];

            $rows[] = [
                'product_id' => $product->id,
                'quantity' => $line['quantity'],
                'unit_cost_cents' => $costCents,
            ];
        }

        return $rows;
    }
}
