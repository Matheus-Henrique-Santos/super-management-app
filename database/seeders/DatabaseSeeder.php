<?php

namespace Database\Seeders;

use App\Models\Tenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed a demo company and its owner. Safe to run more than once.
     */
    public function run(): void
    {
        $tenant = Tenant::query()->where('slug', 'empresa-demo')->first()
            ?? Tenant::create(['name' => 'Empresa Demo']);

        $tenant->users()->firstOrCreate(
            ['email' => 'gestor@example.com'],
            ['name' => 'Gestor Demo', 'password' => Hash::make('password'), 'email_verified_at' => now()],
        );
    }
}
