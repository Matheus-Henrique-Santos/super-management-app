<?php

namespace Database\Seeders;

use App\Actions\Catalog\SyncProductSuppliers;
use App\Enums\ProductUnit;
use App\Enums\TenantRole;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed a demo company, its owner (gestor@example.com / password), a few suppliers and products. Safe to run more than once.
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

            $this->seedProducts();
        });
    }

    private function seedProducts(): void
    {
        $supplier = fn (string $cnpj): int => Supplier::query()->where('cnpj', $cnpj)->value('id');

        // sku => [attributes, [supplier cnpj => [cost, lead time in days]]]
        $products = [
            'CX-PAP-4030' => [
                ['name' => 'Caixa de papelão 40x30x20', 'unit' => ProductUnit::Box, 'price_cents' => 690, 'min_stock' => 50, 'max_stock' => 300, 'length_mm' => 400, 'width_mm' => 300, 'height_mm' => 200],
                ['11222333000181' => ['3,90', 5], '11444777000161' => ['4,25', 2]],
            ],
            'FITA-48-TR' => [
                ['name' => 'Fita adesiva transparente 48mm', 'unit' => ProductUnit::Unit, 'price_cents' => 1250, 'min_stock' => 20, 'max_stock' => 120],
                ['11222333000181' => ['7,40', 5]],
            ],
            'PRF-SEXT-8' => [
                ['name' => 'Parafuso sextavado 8mm', 'unit' => ProductUnit::Gram, 'price_cents' => 9, 'min_stock' => 2000, 'max_stock' => null, 'weight_g' => 1],
                ['11444777000161' => ['0,04', 3]],
            ],
            'QJ-MUS-KG' => [
                ['name' => 'Queijo muçarela', 'unit' => ProductUnit::Kilogram, 'price_cents' => 4990, 'min_stock' => 10, 'max_stock' => 40],
                ['12ABC34501DE35' => ['32,00', 1]],
            ],
        ];

        foreach ($products as $sku => [$attributes, $terms]) {
            $product = Product::withTrashed()->firstOrCreate(['sku' => $sku], $attributes);

            $links = [];

            foreach ($terms as $cnpj => [$cost, $leadTime]) {
                $links[$supplier($cnpj)] = ['cost' => Money::parse($cost), 'lead_time_days' => $leadTime];
            }

            app(SyncProductSuppliers::class)->handle($product, $links);
        }
    }
}
