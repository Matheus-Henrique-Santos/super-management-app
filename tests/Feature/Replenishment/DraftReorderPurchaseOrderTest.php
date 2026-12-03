<?php

use App\Actions\Catalog\SyncProductSuppliers;
use App\Actions\Purchasing\DraftReorderPurchaseOrder;
use App\Enums\PurchaseOrderStatus;
use App\Inventory\StockLedger;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Purchasing\Exceptions\InvalidPurchaseOrder;
use App\Purchasing\Exceptions\NothingToReorder;
use App\Support\Money;
use App\Tenancy\CurrentTenant;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->manager = User::factory()->for($this->tenant)->manager()->create();
    $this->actingAs($this->manager);

    $this->matriz = Warehouse::factory()->for($this->tenant)->create(['code' => 'MATRIZ']);
    $this->central = Supplier::factory()->for($this->tenant)->create();
    $this->outro = Supplier::factory()->for($this->tenant)->create();

    $this->caixa = Product::factory()->for($this->tenant)->create(['sku' => 'CX-40', 'min_stock' => 50, 'max_stock' => 200]);
    $this->fita = Product::factory()->for($this->tenant)->create(['sku' => 'FITA', 'min_stock' => 10, 'max_stock' => null]);
    $this->cola = Product::factory()->for($this->tenant)->create(['sku' => 'COLA', 'min_stock' => 5, 'max_stock' => 20]);

    app(SyncProductSuppliers::class)->handle($this->caixa, [$this->central->id => ['cost' => Money::parse('3,90'), 'lead_time_days' => 5]]);
    app(SyncProductSuppliers::class)->handle($this->fita, [$this->central->id => ['cost' => Money::parse('7,40'), 'lead_time_days' => 5]]);
    app(SyncProductSuppliers::class)->handle($this->cola, [$this->outro->id => ['cost' => Money::parse('12,00'), 'lead_time_days' => 2]]);

    app(StockLedger::class)->receive($this->caixa, $this->matriz, 30);
    app(StockLedger::class)->receive($this->fita, $this->matriz, 50);

    $this->draft = app(DraftReorderPurchaseOrder::class);
});

it('creates a draft with the suggested quantities of that supplier at its registered costs', function () {
    $this->fita->update(['min_stock' => 80]);

    $order = $this->draft->handle($this->matriz, $this->central, $this->manager);

    expect($order->status)->toBe(PurchaseOrderStatus::Draft)
        ->and($order->supplier_id)->toBe($this->central->id)
        ->and($order->warehouse_id)->toBe($this->matriz->id)
        ->and($order->created_by)->toBe($this->manager->id)
        ->and($order->notes)->toContain('reposição')
        ->and($order->items()->orderBy('product_id')->get(['product_id', 'quantity', 'unit_cost_cents'])->toArray())->toBe([
            ['product_id' => $this->caixa->id, 'quantity' => 170, 'unit_cost_cents' => 390],
            ['product_id' => $this->fita->id, 'quantity' => 30, 'unit_cost_cents' => 740],
        ]);
});

it('leaves products of other suppliers out of the draft', function () {
    $order = $this->draft->handle($this->matriz, $this->central);

    expect($order->items()->pluck('product_id')->all())->toBe([$this->caixa->id]);
});

it('does not generate the same draft twice', function () {
    $this->draft->handle($this->matriz, $this->central);

    expect(fn () => $this->draft->handle($this->matriz, $this->central))->toThrow(NothingToReorder::class)
        ->and(PurchaseOrder::query()->count())->toBe(1);
});

it('refuses when the supplier has nothing to reorder', function () {
    $idle = Supplier::factory()->for($this->tenant)->create();

    expect(fn () => $this->draft->handle($this->matriz, $idle))->toThrow(NothingToReorder::class);
});

it('refuses a supplier or user from another company', function () {
    $other = Tenant::factory()->create();
    $foreignSupplier = app(CurrentTenant::class)->runAs($other, fn () => Supplier::factory()->for($other)->create());
    $foreignUser = User::factory()->for($other)->create();

    expect(fn () => $this->draft->handle($this->matriz, $foreignSupplier))->toThrow(InvalidPurchaseOrder::class)
        ->and(fn () => $this->draft->handle($this->matriz, $this->central, $foreignUser))->toThrow(InvalidPurchaseOrder::class)
        ->and(PurchaseOrder::query()->count())->toBe(0);
});
