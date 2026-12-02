<?php

namespace Database\Seeders;

use App\Enums\TenantRole;
use App\Models\Tenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed a demo company and its owner (gestor@example.com / password). Safe to run more than once.
     */
    public function run(): void
    {
        $tenant = Tenant::query()->where('slug', 'empresa-demo')->first()
            ?? Tenant::create(['name' => 'Empresa Demo']);

        $owner = $tenant->users()->firstOrNew(
            ['email' => 'gestor@example.com'],
            ['name' => 'Gestor Demo', 'password' => Hash::make('password')],
        );
        $owner->forceFill(['role' => TenantRole::Owner, 'email_verified_at' => $owner->email_verified_at ?? now()])->save();
    }
}
