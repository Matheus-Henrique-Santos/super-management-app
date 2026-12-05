<?php

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceipt;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Database\Seeders\DatabaseSeeder;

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

it('creates no demo company or demo owner in production', function () {
    app()['env'] = 'production';

    // Called directly: `db:seed` itself would stop at the production confirmation.
    app(DatabaseSeeder::class)->setContainer(app())->__invoke();

    app()['env'] = 'testing';

    expect(Tenant::query()->where('slug', 'empresa-demo')->exists())->toBeFalse()
        ->and(User::query()->where('email', 'gestor@example.com')->exists())->toBeFalse();
});
