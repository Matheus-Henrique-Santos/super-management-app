<?php

namespace Database\Factories;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Bare order header, for listing and permission tests. Orders with lines are built
 * through CreatePurchaseOrder, which is what the application uses.
 *
 * @extends Factory<PurchaseOrder>
 */
class PurchaseOrderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'number' => fake()->unique()->numberBetween(1, 999_999),
            'supplier_id' => fn (array $attributes) => Supplier::factory()->state(['tenant_id' => $attributes['tenant_id']]),
            'warehouse_id' => fn (array $attributes) => Warehouse::factory()->state(['tenant_id' => $attributes['tenant_id']]),
            'status' => PurchaseOrderStatus::Draft,
        ];
    }

    public function status(PurchaseOrderStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}
