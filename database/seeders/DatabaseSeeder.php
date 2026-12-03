<?php

namespace Database\Seeders;

use App\Enums\TenantRole;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed a demo company, its owner (gestor@example.com / password) and a few suppliers. Safe to run more than once.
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

        app(CurrentTenant::class)->runAs($tenant, function (): void {
            $suppliers = [
                ['cnpj' => '11222333000181', 'name' => 'Atacadão Paulista de Embalagens Ltda', 'trade_name' => 'Paulista Embalagens', 'city' => 'São Paulo', 'state' => 'SP'],
                ['cnpj' => '11444777000161', 'name' => 'Distribuidora Mineira de Ferragens S.A.', 'trade_name' => 'Ferragens Minas', 'city' => 'Belo Horizonte', 'state' => 'MG'],
                // Alphanumeric CNPJ, issued by the Receita Federal since July 2026.
                ['cnpj' => '12ABC34501DE35', 'name' => 'Laticínios Serra Azul Ltda', 'trade_name' => null, 'city' => 'Curitiba', 'state' => 'PR'],
            ];

            foreach ($suppliers as $attributes) {
                Supplier::withTrashed()->firstOrCreate(['cnpj' => $attributes['cnpj']], $attributes);
            }
        });
    }
}
