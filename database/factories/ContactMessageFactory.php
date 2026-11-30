<?php

namespace Database\Factories;

use App\Enums\ContactReason;
use App\Models\ContactMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactMessage>
 */
class ContactMessageFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '(11) 3333-4444',
            'email' => fake()->unique()->safeEmail(),
            'reason' => fake()->randomElement(ContactReason::cases()),
            'message' => fake()->paragraph(),
        ];
    }
}
