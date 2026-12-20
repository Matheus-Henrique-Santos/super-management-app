<?php

use App\Enums\PurchaseOrderStatus;
use App\Livewire\Products\ProductEditor;
use App\Livewire\Suppliers\SupplierTable;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceipt;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Database\Seeders\DatabaseSeeder;
use Livewire\Livewire;

it('seeds one partially received purchase order, even when run twice', function () {
    $this->seed();
    $this->seed();

    $tenant = Tenant::query()->where('slug', 'empresa-demo')->firstOrFail();

    app(CurrentTenant::class)->runAs($tenant, function () {
        $order = PurchaseOrder::query()->with('items')->sole();

        expect($order->status)->toBe(PurchaseOrderStatus::PartiallyReceived)
            ->and($order->items)->toHaveCount(2)
            ->and($order->items->sum('received_quantity'))->toBe(60)
            ->and(PurchaseReceipt::query()->count())->toBe(1);
    });
});

it('keeps what was changed on screen when the stack restarts and seeds again', function () {
    $this->seed();

    $owner = User::query()->where('email', 'gestor@example.com')->firstOrFail();
    $this->actingAs($owner);

    $product = Product::query()->where('sku', 'FITA-48-TR')->firstOrFail();

    Livewire::test(ProductEditor::class, ['product' => $product])
        ->set('form.supplierLinks.0.cost', '9,99')
        ->call('save')
        ->assertHasNoErrors();

    Livewire::test(SupplierTable::class)
        ->call('delete', Supplier::query()->where('cnpj', '11222333000181')->firstOrFail()->id)
        ->assertOk();

    $this->seed();

    $this->assertDatabaseHas('product_supplier', ['product_id' => $product->id, 'cost_cents' => 999]);

    expect(Supplier::query()->where('cnpj', '11222333000181')->exists())->toBeFalse()
        ->and(PurchaseOrder::query()->count())->toBe(1);
});

it('creates no demo company or demo owner in production', function () {
    app()['env'] = 'production';

    // Called directly: `db:seed` itself would stop at the production confirmation.
    app(DatabaseSeeder::class)->setContainer(app())->__invoke();

    app()['env'] = 'testing';

    expect(Tenant::query()->where('slug', 'empresa-demo')->exists())->toBeFalse()
        ->and(User::query()->where('email', 'gestor@example.com')->exists())->toBeFalse();
});
