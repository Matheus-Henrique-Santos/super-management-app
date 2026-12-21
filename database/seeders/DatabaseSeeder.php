<?php

namespace Database\Seeders;

use App\Actions\Catalog\SyncProductSuppliers;
use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Actions\Purchasing\ReceivePurchaseOrder;
use App\Actions\Purchasing\SubmitPurchaseOrder;
use App\Enums\ProductUnit;
use App\Enums\TenantRole;
use App\Inventory\StockLedger;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed a demo company, its owner (gestor@example.com / password), a few suppliers, products, two warehouses, opening stock and a partially received purchase order. Safe to run more than once; does nothing in production.
     */
    public function run(): void
    {
        // The demo owner signs in with a published password: never in production.
        if (app()->isProduction()) {
            return;
        }

        $tenant = Tenant::query()->where('slug', 'empresa-demo')->first()
            ?? Tenant::create(['name' => 'Empresa Demo']);

        $owner = $tenant->users()->firstOrNew(
            ['email' => 'gestor@example.com'],
            ['name' => 'Gestor Demo', 'password' => Hash::make('password')],
        );
        $owner->forceFill(['role' => TenantRole::Owner, 'email_verified_at' => $owner->email_verified_at ?? now()])->save();

        app(CurrentTenant::class)->runAs($tenant, function () use ($owner): void {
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
            $this->seedStock();
            $this->seedPurchaseOrders($owner);
        });

        $this->call(DevUserSeeder::class);
    }

    private function seedProducts(): void
    {
        $supplier = fn (string $cnpj): int => (int) Supplier::query()->where('cnpj', $cnpj)->firstOrFail()->id;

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

            // The container seeds on every start: costs and suppliers edited since then stay as they are.
            if (! $product->wasRecentlyCreated) {
                continue;
            }

            $links = [];

            foreach ($terms as $cnpj => [$cost, $leadTime]) {
                $links[$supplier($cnpj)] = ['cost' => Money::parse($cost), 'lead_time_days' => $leadTime];
            }

            app(SyncProductSuppliers::class)->handle($product, $links);
        }
    }

    private function seedStock(): void
    {
        $matriz = Warehouse::query()->firstOrCreate(['code' => 'MATRIZ'], ['name' => 'Matriz', 'city' => 'São Paulo', 'state' => 'SP']);
        $loja = Warehouse::query()->firstOrCreate(['code' => 'LOJA-CTBA'], ['name' => 'Loja Curitiba', 'city' => 'Curitiba', 'state' => 'PR']);

        // The ledger is append-only: opening balances are recorded once, on the first run.
        if (StockMovement::query()->exists()) {
            return;
        }

        $ledger = app(StockLedger::class);
        $product = fn (string $sku): Product => Product::query()->where('sku', $sku)->firstOrFail();

        $ledger->receive($product('CX-PAP-4030'), $matriz, 220, 'Saldo inicial');
        $ledger->receive($product('FITA-48-TR'), $matriz, 15, 'Saldo inicial');
        $ledger->receive($product('PRF-SEXT-8'), $matriz, 5000, 'Saldo inicial');
        $ledger->receive($product('QJ-MUS-KG'), $loja, 12, 'Saldo inicial');
        $ledger->transfer($product('CX-PAP-4030'), $matriz, $loja, 40, 'Abastecimento da loja');
    }

    /**
     * One order sent to the packaging supplier, with part of it already delivered.
     */
    private function seedPurchaseOrders(User $owner): void
    {
        if (PurchaseOrder::query()->exists()) {
            return;
        }

        $supplier = Supplier::query()->where('cnpj', '11222333000181')->firstOrFail();
        $matriz = Warehouse::query()->where('code', 'MATRIZ')->firstOrFail();
        $product = fn (string $sku): Product => Product::query()->where('sku', $sku)->firstOrFail();

        $order = app(CreatePurchaseOrder::class)->handle($supplier, $matriz, [
            ['product' => $product('FITA-48-TR'), 'quantity' => 100],
            ['product' => $product('CX-PAP-4030'), 'quantity' => 80],
        ], $owner, 'Reposição de embalagens');

        app(SubmitPurchaseOrder::class)->handle($order);

        $fita = $order->items()->where('product_id', $product('FITA-48-TR')->id)->value('id');

        app(ReceivePurchaseOrder::class)->handle($order, [(int) $fita => 60], (string) Str::uuid(), $owner);
    }
}
