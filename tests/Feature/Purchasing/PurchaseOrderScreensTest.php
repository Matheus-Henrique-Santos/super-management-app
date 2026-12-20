<?php

use App\Actions\Catalog\SyncProductSuppliers;
use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Actions\Purchasing\SubmitPurchaseOrder;
use App\Enums\PurchaseOrderStatus;
use App\Inventory\StockLedger;
use App\Livewire\PurchaseOrders\PurchaseOrderDetail;
use App\Livewire\PurchaseOrders\PurchaseOrderEditor;
use App\Livewire\PurchaseOrders\PurchaseOrderTable;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceipt;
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
    $this->supplier = Supplier::factory()->for($this->tenant)->create(['trade_name' => 'Paulista Embalagens']);
    $this->warehouse = Warehouse::factory()->for($this->tenant)->create(['code' => 'MATRIZ']);
    $this->caixa = Product::factory()->for($this->tenant)->create(['sku' => 'CX-40', 'name' => 'Caixa 40x30']);
    $this->fita = Product::factory()->for($this->tenant)->create(['sku' => 'FITA-48', 'name' => 'Fita adesiva']);

    $this->actingAs($this->manager);

    app(SyncProductSuppliers::class)->handle($this->caixa, [$this->supplier->id => ['cost' => Money::parse('3,90'), 'lead_time_days' => 5]]);
});

function screenOrder(object $test, bool $submit = true): PurchaseOrder
{
    $order = app(CreatePurchaseOrder::class)->handle($test->supplier, $test->warehouse, [
        ['product' => $test->caixa, 'quantity' => 100],
        ['product' => $test->fita, 'quantity' => 10, 'unit_cost' => Money::parse('7,40')],
    ], $test->manager);

    return $submit ? app(SubmitPurchaseOrder::class)->handle($order) : $order;
}

function orderDetail(User $user, PurchaseOrder $order): mixed
{
    return Livewire::actingAs($user)->test(PurchaseOrderDetail::class, ['order' => $order]);
}

it('lets every role see purchase orders but only managers create them', function () {
    $order = screenOrder($this);

    $this->actingAs($this->operator)->get(route('purchase-orders.index'))->assertOk()->assertSeeLivewire(PurchaseOrderTable::class);
    $this->actingAs($this->operator)->get(route('purchase-orders.show', $order))->assertOk()->assertSee('PC-000001');
    $this->actingAs($this->operator)->get(route('purchase-orders.create'))->assertForbidden();
    $this->actingAs($this->manager)->get(route('purchase-orders.create'))->assertOk()->assertSeeLivewire(PurchaseOrderEditor::class);
});

it('sends guests to the login page', function () {
    auth()->forgetUser();

    $this->get(route('purchase-orders.index'))->assertRedirect(route('login'));
});

it('answers 404 for an order of another company', function () {
    $order = screenOrder($this);
    $stranger = User::factory()->owner()->create();

    $this->actingAs($stranger)->get(route('purchase-orders.show', $order))->assertNotFound();
});

it('lists the orders waiting for delivery by default, with their totals', function () {
    $open = screenOrder($this);
    $draft = screenOrder($this, submit: false);

    Livewire::actingAs($this->operator)->test(PurchaseOrderTable::class)
        ->assertSee($open->code())
        ->assertSee('R$ 464,00')
        ->assertDontSee($draft->code())
        ->set('status', 'todos')
        ->assertSee($draft->code())
        ->set('status', PurchaseOrderStatus::Draft->value)
        ->assertSee($draft->code())
        ->assertDontSee($open->code());
});

it('creates a draft using the supplier cost when the cost is left blank', function () {
    $component = Livewire::test(PurchaseOrderEditor::class)
        ->set('form.supplierId', (string) $this->supplier->id)
        ->set('form.warehouseId', (string) $this->warehouse->id)
        ->set('form.lines.0.productId', (string) $this->caixa->id)
        ->assertSee('Em branco usa o custo cadastrado com o fornecedor: R$ 3,90.')
        ->set('form.lines.0.quantity', '50')
        ->call('addLine')
        ->set('form.lines.1.productId', (string) $this->fita->id)
        ->set('form.lines.1.quantity', '5')
        ->set('form.lines.1.unitCost', '7,25')
        ->set('form.notes', 'Urgente')
        ->call('save')
        ->assertHasNoErrors();

    $order = PurchaseOrder::query()->with('items')->sole();

    $component->assertRedirect(route('purchase-orders.show', $order));

    expect($order->status)->toBe(PurchaseOrderStatus::Draft)
        ->and($order->created_by)->toBe($this->manager->id)
        ->and($order->notes)->toBe('Urgente')
        ->and($order->items->pluck('unit_cost_cents', 'product_id')->all())->toBe([
            $this->caixa->id => 390,
            $this->fita->id => 725,
        ]);
});

it('shows a field error, not a 500, when a product is deleted while the order is being saved', function () {
    $component = Livewire::test(PurchaseOrderEditor::class)
        ->set('form.supplierId', (string) $this->supplier->id)
        ->set('form.warehouseId', (string) $this->warehouse->id)
        ->set('form.lines.0.productId', (string) $this->caixa->id)
        ->set('form.lines.0.quantity', '5');

    // A colleague moves it to the trash after validation, before the order is written.
    Product::retrieved(function (Product $product): void {
        if ($product->is($this->caixa)) {
            $product->setAttribute('deleted_at', now());
        }
    });

    $component->call('save')
        ->assertHasErrors(['form.lines'])
        ->assertSee('O produto CX-40 foi excluído e não pode ser pedido.')
        ->assertNoRedirect();

    expect(PurchaseOrder::query()->count())->toBe(0);
});

it('asks for the cost when the supplier has none for the product', function () {
    Livewire::test(PurchaseOrderEditor::class)
        ->set('form.supplierId', (string) $this->supplier->id)
        ->set('form.warehouseId', (string) $this->warehouse->id)
        ->set('form.lines.0.productId', (string) $this->fita->id)
        ->set('form.lines.0.quantity', '5')
        ->call('save')
        ->assertHasErrors(['form.lines.0.unitCost']);

    expect(PurchaseOrder::query()->count())->toBe(0);
});

it('validates the order form', function (string $field, mixed $value, string $error) {
    Livewire::test(PurchaseOrderEditor::class)
        ->set('form.supplierId', (string) $this->supplier->id)
        ->set('form.warehouseId', (string) $this->warehouse->id)
        ->set('form.lines.0.productId', (string) $this->caixa->id)
        ->set('form.lines.0.quantity', '5')
        ->call('addLine')
        ->set('form.lines.1.productId', (string) $this->fita->id)
        ->set('form.lines.1.quantity', '5')
        ->set('form.lines.1.unitCost', '1,00')
        ->set($field, $value === 'caixa' ? (string) $this->caixa->id : $value)
        ->call('save')
        ->assertHasErrors([$error]);

    expect(PurchaseOrder::query()->count())->toBe(0);
})->with([
    'zero quantity' => ['form.lines.0.quantity', '0', 'form.lines.0.quantity'],
    'fractional quantity' => ['form.lines.0.quantity', '1,5', 'form.lines.0.quantity'],
    'same product twice' => ['form.lines.1.productId', 'caixa', 'form.lines.1.productId'],
    'cost not in reais' => ['form.lines.1.unitCost', 'abc', 'form.lines.1.unitCost'],
    'past delivery date' => ['form.expectedOn', '2000-01-01', 'form.expectedOn'],
    'missing warehouse' => ['form.warehouseId', '', 'form.warehouseId'],
]);

it('refuses a bar code typed as the unit cost instead of breaking the screens that add it up', function () {
    Livewire::test(PurchaseOrderEditor::class)
        ->set('form.supplierId', (string) $this->supplier->id)
        ->set('form.warehouseId', (string) $this->warehouse->id)
        ->set('form.lines.0.productId', (string) $this->caixa->id)
        ->set('form.lines.0.quantity', '2')
        ->set('form.lines.0.unitCost', '7891234567895')
        ->call('save')
        ->assertHasErrors(['form.lines.0.unitCost'])
        ->assertSee('pode ser de no máximo R$ 10.000.000,00');

    expect(PurchaseOrder::query()->count())->toBe(0);
});

it('refuses an order whose total goes past the limit', function () {
    $fill = fn (string $quantity) => Livewire::test(PurchaseOrderEditor::class)
        ->set('form.supplierId', (string) $this->supplier->id)
        ->set('form.warehouseId', (string) $this->warehouse->id)
        ->set('form.lines.0.productId', (string) $this->caixa->id)
        ->set('form.lines.0.quantity', $quantity)
        ->set('form.lines.0.unitCost', '10.000.000,00')
        ->call('addLine')
        ->set('form.lines.1.productId', (string) $this->fita->id)
        ->set('form.lines.1.quantity', '1')
        ->set('form.lines.1.unitCost', '1,00')
        ->call('save');

    $fill('1000000')
        ->assertHasErrors(['form.lines'])
        ->assertSee('O total do pedido passa do limite em FITA-48');

    expect(PurchaseOrder::query()->count())->toBe(0);

    $fill('999999')->assertHasNoErrors();

    $this->get(route('purchase-orders.show', PurchaseOrder::query()->sole()))->assertOk()->assertSee('R$ 9.999.990.000.001,00');
    $this->get(route('purchase-orders.index', ['situacao' => 'todos']))->assertOk()->assertSee('R$ 9.999.990.000.001,00');
});

it('refuses a supplier of another company', function () {
    $other = Tenant::factory()->create();
    $foreign = app(CurrentTenant::class)->runAs($other, fn () => Supplier::factory()->for($other)->create());

    Livewire::test(PurchaseOrderEditor::class)
        ->set('form.supplierId', (string) $foreign->id)
        ->set('form.warehouseId', (string) $this->warehouse->id)
        ->set('form.lines.0.productId', (string) $this->caixa->id)
        ->set('form.lines.0.quantity', '5')
        ->set('form.lines.0.unitCost', '1,00')
        ->call('save')
        ->assertHasErrors(['form.supplierId']);
});

it('blocks operators from creating orders even through the component', function () {
    Livewire::actingAs($this->operator)->test(PurchaseOrderEditor::class)->assertForbidden();
});

it('lets a manager send a draft and cancel it', function () {
    $order = screenOrder($this, submit: false);

    orderDetail($this->manager, $order)
        ->assertSee('Enviar ao fornecedor')
        ->call('submit')
        ->assertSee('Pedido PC-000001 enviado ao fornecedor.')
        ->assertDontSee('Enviar ao fornecedor')
        ->call('cancel')
        ->assertSee('Cancelado');

    expect($order->refresh()->status)->toBe(PurchaseOrderStatus::Cancelled);
});

it('does not let operators send or cancel orders', function () {
    $order = screenOrder($this, submit: false);

    orderDetail($this->operator, $order)
        ->assertDontSee('Enviar ao fornecedor')
        ->call('submit')
        ->assertForbidden();

    expect($order->refresh()->status)->toBe(PurchaseOrderStatus::Draft);
});

it('lets an operator receive part of a delivery into stock', function () {
    $order = screenOrder($this);
    $line = $order->items()->where('product_id', $this->caixa->id)->value('id');

    orderDetail($this->operator, $order)
        ->set("quantities.{$line}", '40')
        ->call('receive')
        ->assertHasNoErrors()
        ->assertSee('Recebimento registrado no pedido PC-000001')
        ->assertSee('Recebido parcialmente')
        ->assertSet('quantities', []);

    expect(app(StockLedger::class)->balance($this->caixa, $this->warehouse))->toBe(40)
        ->and(PurchaseReceipt::query()->sole()->user_id)->toBe($this->operator->id);
});

it('uses a new receipt key after each delivery, so two deliveries are two receipts', function () {
    $order = screenOrder($this);
    $line = $order->items()->where('product_id', $this->caixa->id)->value('id');

    $component = orderDetail($this->operator, $order);
    $firstKey = $component->get('receiptKey');

    $component->set("quantities.{$line}", '10')->call('receive')
        ->set("quantities.{$line}", '10')->call('receive');

    expect($component->get('receiptKey'))->not->toBe($firstKey)
        ->and(PurchaseReceipt::query()->count())->toBe(2)
        ->and(app(StockLedger::class)->balance($this->caixa, $this->warehouse))->toBe(20);
});

it('does not let the client choose the receipt key', function () {
    $order = screenOrder($this);

    expect(fn () => orderDetail($this->operator, $order)->set('receiptKey', 'forged'))
        ->toThrow(Exception::class, 'Cannot update locked property');
});

it('shows what is wrong with a receipt instead of recording it', function () {
    $order = screenOrder($this);
    $line = $order->items()->where('product_id', $this->fita->id)->value('id');

    orderDetail($this->operator, $order)
        ->call('receive')
        ->assertHasErrors(['quantities'])
        ->set("quantities.{$line}", '11')
        ->call('receive')
        ->assertHasErrors(["quantities.{$line}"])
        ->assertSee('Acima do pendente: faltam 10.')
        ->set("quantities.{$line}", '-1')
        ->call('receive')
        ->assertHasErrors(["quantities.{$line}"]);

    expect(PurchaseReceipt::query()->count())->toBe(0)
        ->and(app(StockLedger::class)->balance($this->fita, $this->warehouse))->toBe(0);
});

it('hides the receipt form on drafts', function () {
    $order = screenOrder($this, submit: false);

    orderDetail($this->operator, $order)->assertDontSee('REGISTRAR RECEBIMENTO');
});

it('counts the open orders on the dashboard', function () {
    screenOrder($this);
    screenOrder($this, submit: false);

    $this->get(route('dashboard'))->assertOk()->assertSeeInOrder(['Pedidos aguardando entrega', '1']);
});

it('accepts today in Brasília as the forecast, also late at night', function () {
    // 22:30 in Brasília is already 01:30 of the next day in UTC.
    $this->travelTo(Carbon::parse('2026-03-10 22:30', 'America/Sao_Paulo'));

    $fill = fn (string $day) => Livewire::test(PurchaseOrderEditor::class)
        ->set('form.supplierId', (string) $this->supplier->id)
        ->set('form.warehouseId', (string) $this->warehouse->id)
        ->set('form.lines.0.productId', (string) $this->caixa->id)
        ->set('form.lines.0.quantity', '5')
        ->set('form.expectedOn', $day)
        ->call('save');

    $fill('2026-03-09')->assertHasErrors(['form.expectedOn']);
    $fill('2026-03-10')->assertHasNoErrors();

    expect(PurchaseOrder::query()->sole()->expected_on->toDateString())->toBe('2026-03-10');
});
