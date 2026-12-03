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
        $min = fake()->numberBetween(0, 20);

        return [
            'tenant_id' => Tenant::factory(),
            'sku' => fake()->unique()->bothify('???-#####'),
            'name' => ucfirst(fake()->unique()->words(3, true)),
            'description' => null,
            'unit' => fake()->randomElement(ProductUnit::cases()),
            'price_cents' => fake()->numberBetween(100, 100_000),
            'min_stock' => $min,
            'max_stock' => $min + fake()->numberBetween(0, 100),
        ];
    }
}
