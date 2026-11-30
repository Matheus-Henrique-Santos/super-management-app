<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed a demo account. Safe to run more than once.
     */
    public function run(): void
    {
        User::query()->firstOrCreate(
            ['email' => 'gestor@example.com'],
            ['name' => 'Gestor Demo', 'password' => Hash::make('password'), 'email_verified_at' => now()],
        );
    }
}
