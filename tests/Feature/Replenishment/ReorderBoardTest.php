<?php

use App\Actions\Catalog\SyncProductSuppliers;
use App\Enums\PurchaseOrderStatus;
use App\Livewire\PurchaseOrders\PurchaseOrderDetail;
use App\Livewire\Replenishment\ReorderBoard;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->manager = User::factory()->for($this->tenant)->manager()->create();
    $this->operator = User::factory()->for($this->tenant)->operator()->create();
    $this->actingAs($this->manager);

    $this->matriz = Warehouse::factory()->for($this->tenant)->create(['code' => 'MATRIZ']);
    $this->loja = Warehouse::factory()->for($this->tenant)->create(['code' => 'LOJA']);
    $this->supplier = Supplier::factory()->for($this->tenant)->create(['trade_name' => 'Paulista Embalagens']);
    $this->caixa = Product::factory()->for($this->tenant)->create(['sku' => 'CX-40', 'name' => 'Caixa 40x30', 'min_stock' => 50, 'max_stock' => 200]);
    Product::factory()->for($this->tenant)->create(['sku' => 'ORFAO', 'name' => 'Item sem fornecedor', 'min_stock' => 5, 'max_stock' => 5]);

    app(SyncProductSuppliers::class)->handle($this->caixa, [$this->supplier->id => ['cost' => Money::parse('3,90'), 'lead_time_days' => 5]]);
});

it('shows the page and links it in the menu', function () {
    $this->get(route('replenishment.index'))
        ->assertOk()
        ->assertSee('Reposição')
        ->assertSee('href="'.route('replenishment.index').'"', false)
        ->assertSeeLivewire(ReorderBoard::class);
});

it('groups the suggestions by warehouse and supplier with the estimated total', function () {
    Livewire::test(ReorderBoard::class)
        ->assertSee('MATRIZ · Paulista Embalagens')
        ->assertSee('LOJA · Paulista Embalagens')
        ->assertSee('CX-40 — Caixa 40x30')
        ->assertSee(Money::fromCents(200 * 390)->format())
        ->assertSee('Sem fornecedor cadastrado')
        ->assertSee('Gerar pedido rascunho')
        ->set('warehouseId', $this->loja->id)
        ->assertDontSee('MATRIZ · Paulista Embalagens');
});

it('generates a draft order and opens it', function () {
    Livewire::test(ReorderBoard::class)
        ->call('draft', $this->matriz->id, $this->supplier->id)
        ->assertRedirect(route('purchase-orders.show', PurchaseOrder::query()->sole()));

    $order = PurchaseOrder::query()->sole();

    expect($order->status)->toBe(PurchaseOrderStatus::Draft)
        ->and($order->warehouse_id)->toBe($this->matriz->id)
        ->and($order->items()->sole()->quantity)->toBe(200);
});

it('keeps a forgotten draft in sight and counts the order as late once the lead time passes', function () {
    $this->travelTo(Carbon::parse('2026-03-10 22:30', 'America/Sao_Paulo'));

    Livewire::test(ReorderBoard::class)->call('draft', $this->matriz->id, $this->supplier->id);

    $order = PurchaseOrder::query()->sole();
    $notice = '1 pedido em rascunho ainda não foi enviado ao fornecedor.';

    $this->get(route('purchase-orders.index'))->assertOk()->assertSee($notice);
    $this->get(route('dashboard'))->assertOk()->assertSee($notice);
    $this->get(route('purchase-orders.index', ['situacao' => 'draft']))->assertOk()->assertSee($order->code())->assertDontSee($notice);

    // Only the branch the draft belongs to.
    Livewire::test(ReorderBoard::class)
        ->set('warehouseId', $this->matriz->id)
        ->assertSee($notice)
        ->assertDontSee('O estoque está em dia')
        ->set('warehouseId', $this->loja->id)
        ->assertDontSee($notice);

    Livewire::test(PurchaseOrderDetail::class, ['order' => $order])->call('submit');

    // Five days of lead time, counted from today in Brasília.
    expect($order->refresh()->expected_on->toDateString())->toBe('2026-03-15');

    $this->get(route('dashboard'))->assertOk()->assertDontSee($notice)->assertDontSee('atrasado');

    $this->travelTo(Carbon::parse('2026-03-16 09:00', 'America/Sao_Paulo'));
    $this->get(route('dashboard'))->assertOk()->assertSee('1 atrasado.');
});

it('explains when the draft was already generated', function () {
    $board = Livewire::test(ReorderBoard::class);

    $board->call('draft', $this->matriz->id, $this->supplier->id);
    $board->call('draft', $this->matriz->id, $this->supplier->id)
        ->assertNoRedirect()
        ->assertSee('já foram pedidos');

    expect(PurchaseOrder::query()->count())->toBe(1);
});

it('lets operators see shortages but not generate orders', function () {
    $this->actingAs($this->operator);

    Livewire::test(ReorderBoard::class)
        ->assertSee('CX-40 — Caixa 40x30')
        ->assertDontSee('Gerar pedido rascunho')
        ->call('draft', $this->matriz->id, $this->supplier->id)
        ->assertForbidden();

    expect(PurchaseOrder::query()->count())->toBe(0);
});

it('does not reach warehouses or suppliers of another company', function () {
    $other = Tenant::factory()->create();
    [$foreignWarehouse, $foreignSupplier] = app(CurrentTenant::class)->runAs($other, fn () => [
        Warehouse::factory()->for($other)->create(),
        Supplier::factory()->for($other)->create(),
    ]);

    Livewire::test(ReorderBoard::class)
        ->call('draft', $foreignWarehouse->id, $this->supplier->id)
        ->assertNotFound();

    Livewire::test(ReorderBoard::class)
        ->call('draft', $this->matriz->id, $foreignSupplier->id)
        ->assertNotFound();

    expect(PurchaseOrder::query()->count())->toBe(0);
});

it('says when everything is stocked', function () {
    Product::query()->delete();

    Livewire::test(ReorderBoard::class)->assertSee('Nada abaixo do mínimo');
});
