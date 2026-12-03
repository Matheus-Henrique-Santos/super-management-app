<?php

namespace Database\Factories;

use App\Enums\BrazilianState;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Support\Cnpj;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'tenant_id' => Tenant::factory(),
            'name' => $name.' Ltda',
            'trade_name' => $name,
            'cnpj' => self::randomCnpj(),
            'email' => fake()->companyEmail(),
            'phone' => fake()->numerify('(11) 9####-####'),
            'city' => fake()->city(),
            'state' => fake()->randomElement(BrazilianState::cases()),
        ];
    }

    public static function randomCnpj(): string
    {
        $base = fake()->unique()->numerify('########').'0001';

        return $base.Cnpj::checkDigits($base);
    }
}
