<?php

use App\Actions\Catalog\SyncProductSuppliers;
use App\Actions\Purchasing\CancelPurchaseOrder;
use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Actions\Purchasing\SubmitPurchaseOrder;
use App\Enums\PurchaseOrderStatus;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Purchasing\Exceptions\InvalidPurchaseOrder;
use App\Purchasing\Exceptions\InvalidPurchaseOrderTransition;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->manager = User::factory()->for($this->tenant)->manager()->create();
    $this->supplier = Supplier::factory()->for($this->tenant)->create();
    $this->warehouse = Warehouse::factory()->for($this->tenant)->create(['code' => 'MATRIZ']);
    $this->caixa = Product::factory()->for($this->tenant)->create(['sku' => 'CX-40', 'name' => 'Caixa 40x30']);
    $this->fita = Product::factory()->for($this->tenant)->create(['sku' => 'FITA-48', 'name' => 'Fita adesiva']);

    $this->actingAs($this->manager);

    app(SyncProductSuppliers::class)->handle($this->caixa, [$this->supplier->id => ['cost' => Money::parse('3,90'), 'lead_time_days' => 5]]);
    app(SyncProductSuppliers::class)->handle($this->fita, [$this->supplier->id => ['cost' => Money::parse('7,40'), 'lead_time_days' => 5]]);

    $this->create = app(CreatePurchaseOrder::class);
});

function draftOrder(object $test, array $lines = []): PurchaseOrder
{
    return $test->create->handle($test->supplier, $test->warehouse, $lines ?: [
        ['product' => $test->caixa, 'quantity' => 100],
        ['product' => $test->fita, 'quantity' => 10],
    ], $test->manager);
}

it('creates a draft with the supplier costs copied onto the lines', function () {
    $order = $this->create->handle($this->supplier, $this->warehouse, [
        ['product' => $this->caixa, 'quantity' => 100],
        ['product' => $this->fita, 'quantity' => 10, 'unit_cost' => Money::parse('7,00')],
    ], $this->manager, '  Entregar pela manhã  ', Carbon::parse('2026-12-10'));

    $order->load('items');

    expect($order->status)->toBe(PurchaseOrderStatus::Draft)
        ->and($order->code())->toBe('PC-000001')
        ->and($order->tenant_id)->toBe($this->tenant->id)
        ->and($order->created_by)->toBe($this->manager->id)
        ->and($order->notes)->toBe('Entregar pela manhã')
        ->and($order->expected_on?->toDateString())->toBe('2026-12-10')
        ->and($order->items->pluck('unit_cost_cents', 'product_id')->all())->toBe([
            $this->caixa->id => 390,
            $this->fita->id => 700,
        ])
        ->and($order->total()->cents)->toBe(100 * 390 + 10 * 700);
});

it('keeps the forecast of the buyer and leaves it blank when no lead time is known', function () {
    $submit = app(SubmitPurchaseOrder::class);

    $chosen = $submit->handle($this->create->handle($this->supplier, $this->warehouse, [
        ['product' => $this->caixa, 'quantity' => 1],
    ], $this->manager, null, Carbon::parse('2026-12-10')));

    DB::table('product_supplier')->delete();

    $unknown = $submit->handle($this->create->handle($this->supplier, $this->warehouse, [
        ['product' => $this->caixa, 'quantity' => 1, 'unit_cost' => Money::parse('1,00')],
    ]));

    expect($chosen->expected_on?->toDateString())->toBe('2026-12-10')
        ->and($unknown->expected_on)->toBeNull();
});

it('keeps the agreed cost when the supplier terms change later', function () {
    $order = draftOrder($this);

    app(SyncProductSuppliers::class)->handle($this->caixa, [$this->supplier->id => ['cost' => Money::parse('5,00'), 'lead_time_days' => 5]]);

    expect($order->items()->where('product_id', $this->caixa->id)->value('unit_cost_cents'))->toBe(390);
});

it('numbers orders sequentially per company', function () {
    $first = draftOrder($this);
    $second = draftOrder($this);

    $otherTenant = Tenant::factory()->create();
    $otherOrder = app(CurrentTenant::class)->runAs($otherTenant, fn () => $this->create->handle(
        Supplier::factory()->for($otherTenant)->create(),
        Warehouse::factory()->for($otherTenant)->create(),
        [['product' => Product::factory()->for($otherTenant)->create(), 'quantity' => 1, 'unit_cost' => Money::parse('1,00')]],
    ));

    expect([$first->code(), $second->code()])->toBe(['PC-000001', 'PC-000002'])
        ->and($otherOrder->number)->toBe(1);
});

it('requires a cost when the supplier has none registered for the product', function () {
    $unlinked = Product::factory()->for($this->tenant)->create(['sku' => 'SEM-CUSTO']);

    expect(fn () => draftOrder($this, [['product' => $unlinked, 'quantity' => 1]]))
        ->toThrow(InvalidPurchaseOrder::class, 'SEM-CUSTO');

    $order = draftOrder($this, [['product' => $unlinked, 'quantity' => 1, 'unit_cost' => Money::parse('2,50')]]);

    expect($order->items()->value('unit_cost_cents'))->toBe(250);
});

it('rejects lines that make no sense', function (string $case, string $message) {
    $lines = match ($case) {
        'zero' => [['product' => $this->caixa, 'quantity' => 0]],
        'negative' => [['product' => $this->caixa, 'quantity' => -3]],
        'duplicate' => [['product' => $this->caixa, 'quantity' => 1], ['product' => $this->caixa, 'quantity' => 2]],
    };

    expect(fn () => draftOrder($this, $lines))->toThrow(InvalidPurchaseOrder::class, $message);

    expect(PurchaseOrder::query()->count())->toBe(0)
        ->and(PurchaseOrderItem::query()->count())->toBe(0);
})->with([
    'zero quantity' => ['zero', 'positive'],
    'negative quantity' => ['negative', 'positive'],
    'same product twice' => ['duplicate', 'more than once'],
]);

it('rejects an order without lines', function () {
    expect(fn () => $this->create->handle($this->supplier, $this->warehouse, []))
        ->toThrow(InvalidPurchaseOrder::class, 'at least one line');
});

it('refuses records from another company', function (string $foreign) {
    $other = Tenant::factory()->create();

    [$supplier, $warehouse, $product] = app(CurrentTenant::class)->runAs($other, fn () => [
        $foreign === 'supplier' ? Supplier::factory()->for($other)->create() : $this->supplier,
        $foreign === 'warehouse' ? Warehouse::factory()->for($other)->create() : $this->warehouse,
        $foreign === 'product' ? Product::factory()->for($other)->create() : $this->caixa,
    ]);

    expect(fn () => $this->create->handle($supplier, $warehouse, [['product' => $product, 'quantity' => 1, 'unit_cost' => Money::parse('1,00')]]))
        ->toThrow(InvalidPurchaseOrder::class, 'same company');

    expect(PurchaseOrder::withoutTenancy()->count())->toBe(0);
})->with(['supplier', 'warehouse', 'product']);

it('refuses trashed suppliers and products', function () {
    $this->fita->delete();

    expect(fn () => draftOrder($this, [['product' => $this->fita, 'quantity' => 1]]))
        ->toThrow(InvalidPurchaseOrder::class, 'FITA-48');

    $this->supplier->delete();

    expect(fn () => draftOrder($this, [['product' => $this->caixa, 'quantity' => 1]]))
        ->toThrow(InvalidPurchaseOrder::class, 'trash');
});

it('keeps number, status, tenant and author out of mass assignment', function (string $attribute, mixed $value) {
    $order = draftOrder($this);

    expect(fn () => $order->fill([$attribute => $value]))->toThrow(MassAssignmentException::class);

    expect($order->refresh()->number)->toBe(1)
        ->and($order->status)->toBe(PurchaseOrderStatus::Draft);
})->with([
    'number' => ['number', 99],
    'status' => ['status', 'received'],
    'tenant' => ['tenant_id', 999],
    'author' => ['created_by', 999],
]);

it('submits a draft and stamps when it was sent', function () {
    $this->travelTo(Carbon::parse('2026-12-06 10:00'));

    $order = app(SubmitPurchaseOrder::class)->handle(draftOrder($this));

    expect($order->status)->toBe(PurchaseOrderStatus::Submitted)
        ->and($order->submitted_at?->toDateTimeString())->toBe('2026-12-06 10:00:00');
});

it('cancels drafts and submitted orders', function (bool $submit) {
    $order = draftOrder($this);

    if ($submit) {
        app(SubmitPurchaseOrder::class)->handle($order);
    }

    app(CancelPurchaseOrder::class)->handle($order);

    expect($order->status)->toBe(PurchaseOrderStatus::Cancelled)
        ->and($order->cancelled_at)->not->toBeNull();
})->with(['draft' => false, 'submitted' => true]);

it('refuses transitions outside the life cycle', function () {
    $order = draftOrder($this);
    app(CancelPurchaseOrder::class)->handle($order);

    expect(fn () => app(SubmitPurchaseOrder::class)->handle($order))
        ->toThrow(InvalidPurchaseOrderTransition::class, 'Cancelado não pode passar para Enviado');

    expect(fn () => app(CancelPurchaseOrder::class)->handle($order))
        ->toThrow(InvalidPurchaseOrderTransition::class);

    expect($order->refresh()->status)->toBe(PurchaseOrderStatus::Cancelled);
});

it('refuses a status jump even when written straight to the model', function () {
    $order = draftOrder($this);

    expect(fn () => $order->forceFill(['status' => PurchaseOrderStatus::Received])->save())
        ->toThrow(InvalidPurchaseOrderTransition::class);

    expect($order->refresh()->status)->toBe(PurchaseOrderStatus::Draft);
});

it('does not show one company the orders of another', function () {
    draftOrder($this);

    $this->actingAs(User::factory()->owner()->create());

    expect(PurchaseOrder::query()->count())->toBe(0)
        ->and(PurchaseOrderItem::query()->count())->toBe(0);
});
