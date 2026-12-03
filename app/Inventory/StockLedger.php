<?php

namespace App\Inventory;

use App\Enums\StockMovementType;
use App\Inventory\Exceptions\InsufficientStock;
use App\Inventory\Exceptions\InvalidStockMovement;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The only way stock changes. Each operation runs in one transaction that:
 *
 * 1. makes sure the stock_levels row exists (INSERT ... ON CONFLICT DO NOTHING);
 * 2. locks it with SELECT ... FOR UPDATE, so concurrent movements on the same
 *    product and warehouse queue up instead of reading a stale balance;
 * 3. refuses anything that would leave the balance negative;
 * 4. appends the movement (with the resulting balance) and updates the level.
 *
 * Transfers lock both levels in a fixed order (warehouse id) to avoid deadlocks,
 * and either both legs are written or neither is.
 */
final class StockLedger
{
    public function receive(Product $product, Warehouse $warehouse, int $quantity, ?string $reason = null, ?User $user = null): StockMovement
    {
        $this->assertPositive($quantity);

        return $this->transaction(fn (): StockMovement => $this->apply(
            $this->lockLevels($product, [$warehouse])[$warehouse->id],
            $product, $warehouse, StockMovementType::Receipt, $quantity, $reason, $user,
        ));
    }

    public function issue(Product $product, Warehouse $warehouse, int $quantity, ?string $reason = null, ?User $user = null): StockMovement
    {
        $this->assertPositive($quantity);

        return $this->transaction(fn (): StockMovement => $this->apply(
            $this->lockLevels($product, [$warehouse])[$warehouse->id],
            $product, $warehouse, StockMovementType::Issue, -$quantity, $reason, $user,
        ));
    }

    /**
     * Sets the balance to what was physically counted. Returns null when the count
     * matches the books: there is nothing to record.
     */
    public function adjust(Product $product, Warehouse $warehouse, int $counted, string $reason, ?User $user = null): ?StockMovement
    {
        if ($counted < 0) {
            throw InvalidStockMovement::countCannotBeNegative($counted);
        }

        if (trim($reason) === '') {
            throw InvalidStockMovement::reasonRequired();
        }

        return $this->transaction(function () use ($product, $warehouse, $counted, $reason, $user): ?StockMovement {
            $level = $this->lockLevels($product, [$warehouse])[$warehouse->id];
            $delta = $counted - $level->quantity;

            if ($delta === 0) {
                return null;
            }

            return $this->apply($level, $product, $warehouse, StockMovementType::Adjustment, $delta, $reason, $user);
        });
    }

    /**
     * @return array{out: StockMovement, in: StockMovement}
     */
    public function transfer(Product $product, Warehouse $from, Warehouse $to, int $quantity, ?string $reason = null, ?User $user = null): array
    {
        $this->assertPositive($quantity);

        if ($from->is($to)) {
            throw InvalidStockMovement::sameWarehouse();
        }

        return $this->transaction(function () use ($product, $from, $to, $quantity, $reason, $user): array {
            $levels = $this->lockLevels($product, [$from, $to]);
            $transferId = (string) Str::uuid7();

            return [
                'out' => $this->apply($levels[$from->id], $product, $from, StockMovementType::TransferOut, -$quantity, $reason, $user, $transferId),
                'in' => $this->apply($levels[$to->id], $product, $to, StockMovementType::TransferIn, $quantity, $reason, $user, $transferId),
            ];
        });
    }

    public function balance(Product $product, Warehouse $warehouse): int
    {
        return (int) StockLevel::withoutTenancy()
            ->where('product_id', $product->id)
            ->where('warehouse_id', $warehouse->id)
            ->value('quantity');
    }

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    private function transaction(callable $callback): mixed
    {
        return DB::transaction($callback);
    }

    /**
     * Creates missing levels and locks all of them, in warehouse id order.
     *
     * @param  list<Warehouse>  $warehouses
     * @return array<int, StockLevel> keyed by warehouse id
     */
    private function lockLevels(Product $product, array $warehouses): array
    {
        foreach ($warehouses as $warehouse) {
            if ($warehouse->tenant_id !== $product->tenant_id) {
                throw InvalidStockMovement::tenantMismatch();
            }
        }

        $ids = array_map(fn (Warehouse $warehouse): int => $warehouse->id, $warehouses);
        sort($ids);
        $now = now();

        // Concurrent first movements race to create the row; the unique index lets exactly one win.
        DB::table('stock_levels')->insertOrIgnore(array_map(fn (int $warehouseId): array => [
            'tenant_id' => $product->tenant_id,
            'product_id' => $product->id,
            'warehouse_id' => $warehouseId,
            'quantity' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ], $ids));

        $locked = StockLevel::withoutTenancy()
            ->where('tenant_id', $product->tenant_id)
            ->where('product_id', $product->id)
            ->whereIn('warehouse_id', $ids)
            ->orderBy('warehouse_id')
            ->lockForUpdate()
            ->get();

        $levels = [];

        foreach ($locked as $level) {
            $levels[$level->warehouse_id] = $level;
        }

        return $levels;
    }

    private function apply(
        StockLevel $level,
        Product $product,
        Warehouse $warehouse,
        StockMovementType $type,
        int $delta,
        ?string $reason,
        ?User $user,
        ?string $transferId = null,
    ): StockMovement {
        $balance = $level->quantity + $delta;

        if ($balance < 0) {
            throw InsufficientStock::for($product, $warehouse, $level->quantity, -$delta);
        }

        $movement = new StockMovement;
        $movement->forceFill([
            'tenant_id' => $product->tenant_id,
            'product_id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'user_id' => $user?->id,
            'type' => $type,
            'quantity' => $delta,
            'balance_after' => $balance,
            'reason' => $reason !== null && trim($reason) !== '' ? trim($reason) : null,
            'transfer_id' => $transferId,
        ])->save();

        $level->forceFill(['quantity' => $balance])->save();

        return $movement;
    }

    private function assertPositive(int $quantity): void
    {
        if ($quantity <= 0) {
            throw InvalidStockMovement::quantityMustBePositive($quantity);
        }
    }
}
