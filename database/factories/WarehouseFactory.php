<?php

namespace Database\Factories;

use App\Enums\BrazilianState;
use App\Models\Tenant;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Warehouse>
 */
class WarehouseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'code' => fake()->unique()->bothify('FL-####'),
            'name' => 'Filial '.fake()->unique()->city(),
            'city' => fake()->city(),
            'state' => fake()->randomElement(BrazilianState::cases()),
        ];
    }
}
