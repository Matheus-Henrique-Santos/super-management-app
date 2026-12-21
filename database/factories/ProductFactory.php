<?php

namespace Database\Factories;

use App\Enums\ProductUnit;
use App\Models\Product;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'sku' => fake()->unique()->bothify('???-#####'),
            'name' => ucfirst(fake()->unique()->words(3, true)),
            'description' => null,
            'unit' => fake()->randomElement(ProductUnit::cases()),
            'price_cents' => fake()->numberBetween(100, 100_000),
            'min_stock' => fake()->numberBetween(0, 20),
            // Never below the minimum, also when the test chooses the minimum.
            'max_stock' => fn (array $attributes): int => $attributes['min_stock'] + fake()->numberBetween(0, 100),
        ];
    }
}
