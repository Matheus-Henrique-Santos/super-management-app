<?php

use App\Actions\Purchasing\CancelPurchaseOrder;
use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Actions\Purchasing\ReceivePurchaseOrder;
use App\Actions\Purchasing\SubmitPurchaseOrder;
use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementType;
use App\Inventory\StockLedger;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseReceipt;
use App\Models\PurchaseReceiptItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Purchasing\Exceptions\InvalidPurchaseOrder;
use App\Purchasing\Exceptions\InvalidPurchaseOrderTransition;
use App\Purchasing\Exceptions\OverReceipt;
use App\Support\Money;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->operator = User::factory()->for($this->tenant)->operator()->create();
    $this->warehouse = Warehouse::factory()->for($this->tenant)->create(['code' => 'MATRIZ']);
    $this->caixa = Product::factory()->for($this->tenant)->create(['name' => 'Caixa 40x30']);
    $this->fita = Product::factory()->for($this->tenant)->create(['name' => 'Fita adesiva']);

    $this->actingAs($this->operator);

    $this->order = app(CreatePurchaseOrder::class)->handle(
        Supplier::factory()->for($this->tenant)->create(),
        $this->warehouse,
        [
            ['product' => $this->caixa, 'quantity' => 100, 'unit_cost' => Money::parse('3,90')],
            ['product' => $this->fita, 'quantity' => 10, 'unit_cost' => Money::parse('7,40')],
        ],
    );
    app(SubmitPurchaseOrder::class)->handle($this->order);

    $this->lines = $this->order->items()->pluck('id', 'product_id')->all();
    $this->receive = app(ReceivePurchaseOrder::class);
    $this->ledger = app(StockLedger::class);
});

/**
 * @param  array<int, int>  $byProduct  quantity keyed by product id
 * @return array<int, int> quantity keyed by order line id
 */
function receiptLines(object $test, array $byProduct): array
{
    $lines = [];

    foreach ($byProduct as $productId => $quantity) {
        $lines[$test->lines[$productId]] = $quantity;
    }

    return $lines;
}

it('receives part of the order into stock and keeps the order open', function () {
    $receipt = $this->receive->handle(
        $this->order,
        receiptLines($this, [$this->caixa->id => 60, $this->fita->id => 0]),
        (string) Str::uuid(),
        $this->operator,
    );

    expect($this->order->status)->toBe(PurchaseOrderStatus::PartiallyReceived)
        ->and($this->order->received_at)->toBeNull()
        ->and($this->ledger->balance($this->caixa, $this->warehouse))->toBe(60)
        ->and($this->ledger->balance($this->fita, $this->warehouse))->toBe(0)
        ->and($receipt->user_id)->toBe($this->operator->id);

    $movement = StockMovement::query()->sole();
    $line = PurchaseReceiptItem::query()->sole();

    expect($movement->type)->toBe(StockMovementType::Receipt)
        ->and($movement->reason)->toBe('Recebimento do pedido PC-000001')
        ->and($movement->user_id)->toBe($this->operator->id)
        ->and($line->stock_movement_id)->toBe($movement->id)
        ->and($line->quantity)->toBe(60)
        ->and($line->purchase_receipt_id)->toBe($receipt->id);

    $items = $this->order->items()->get()->keyBy('product_id');

    expect($items[$this->caixa->id]->received_quantity)->toBe(60)
        ->and($items[$this->caixa->id]->pendingQuantity())->toBe(40)
        ->and($items[$this->fita->id]->received_quantity)->toBe(0);
});

it('closes the order when the last delivery arrives', function () {
    $this->receive->handle($this->order, receiptLines($this, [$this->caixa->id => 60]), (string) Str::uuid());
    $this->receive->handle($this->order, receiptLines($this, [$this->caixa->id => 40, $this->fita->id => 10]), (string) Str::uuid());

    expect($this->order->status)->toBe(PurchaseOrderStatus::Received)
        ->and($this->order->received_at)->not->toBeNull()
        ->and($this->ledger->balance($this->caixa, $this->warehouse))->toBe(100)
        ->and($this->ledger->balance($this->fita, $this->warehouse))->toBe(10)
        ->and(PurchaseReceipt::query()->count())->toBe(2);

    expect(fn () => $this->receive->handle($this->order, receiptLines($this, [$this->caixa->id => 1]), (string) Str::uuid()))
        ->toThrow(InvalidPurchaseOrderTransition::class, 'Recebido não pode receber');
});

it('goes straight to received when everything arrives at once', function () {
    $this->receive->handle($this->order, receiptLines($this, [$this->caixa->id => 100, $this->fita->id => 10]), (string) Str::uuid());

    expect($this->order->status)->toBe(PurchaseOrderStatus::Received);
});

it('does not receive the same delivery twice', function () {
    $key = (string) Str::uuid();
    $lines = receiptLines($this, [$this->caixa->id => 30]);

    $first = $this->receive->handle($this->order, $lines, $key);
    $again = $this->receive->handle($this->order, $lines, $key);

    expect($again->is($first))->toBeTrue()
        ->and(PurchaseReceipt::query()->count())->toBe(1)
        ->and(StockMovement::query()->count())->toBe(1)
        ->and($this->ledger->balance($this->caixa, $this->warehouse))->toBe(30)
        ->and($this->order->items()->where('product_id', $this->caixa->id)->value('received_quantity'))->toBe(30);
});

it('refuses to receive more than is pending and writes nothing', function () {
    $this->receive->handle($this->order, receiptLines($this, [$this->caixa->id => 90]), (string) Str::uuid());

    try {
        $this->receive->handle($this->order, receiptLines($this, [$this->fita->id => 10, $this->caixa->id => 11]), (string) Str::uuid());
        $this->fail('Expected an OverReceipt exception.');
    } catch (OverReceipt $exception) {
        expect($exception->pending)->toBe(10)
            ->and($exception->requested)->toBe(11)
            ->and($exception->getMessage())->toContain('Caixa 40x30');
    }

    expect($this->ledger->balance($this->fita, $this->warehouse))->toBe(0)
        ->and($this->ledger->balance($this->caixa, $this->warehouse))->toBe(90)
        ->and(PurchaseReceipt::query()->count())->toBe(1)
        ->and($this->order->refresh()->status)->toBe(PurchaseOrderStatus::PartiallyReceived);
});

it('does not receive goods on drafts or cancelled orders', function (string $status) {
    $order = app(CreatePurchaseOrder::class)->handle(
        Supplier::factory()->for($this->tenant)->create(),
        $this->warehouse,
        [['product' => $this->caixa, 'quantity' => 5, 'unit_cost' => Money::parse('1,00')]],
    );

    if ($status === 'cancelled') {
        app(CancelPurchaseOrder::class)->handle($order);
    }

    $line = $order->items()->value('id');

    expect(fn () => $this->receive->handle($order, [$line => 5], (string) Str::uuid()))
        ->toThrow(InvalidPurchaseOrderTransition::class);

    expect($this->ledger->balance($this->caixa, $this->warehouse))->toBe(0);
})->with(['draft', 'cancelled']);

it('keeps what already arrived when the rest of the order is cancelled', function () {
    $this->receive->handle($this->order, receiptLines($this, [$this->caixa->id => 25]), (string) Str::uuid());

    app(CancelPurchaseOrder::class)->handle($this->order);

    expect($this->order->status)->toBe(PurchaseOrderStatus::Cancelled)
        ->and($this->ledger->balance($this->caixa, $this->warehouse))->toBe(25);
});

it('rejects lines that belong to another order', function () {
    $other = app(CreatePurchaseOrder::class)->handle(
        Supplier::factory()->for($this->tenant)->create(),
        $this->warehouse,
        [['product' => $this->caixa, 'quantity' => 5, 'unit_cost' => Money::parse('1,00')]],
    );

    $foreignLine = $other->items()->value('id');

    expect(fn () => $this->receive->handle($this->order, [$foreignLine => 1], (string) Str::uuid()))
        ->toThrow(InvalidPurchaseOrder::class, "Line [{$foreignLine}]");
});

it('rejects malformed receipts', function (string $case, string $message) {
    $line = $this->lines[$this->caixa->id];

    [$quantities, $key] = match ($case) {
        'no key' => [[$line => 1], 'not-a-uuid'],
        'negative' => [[$line => -1], (string) Str::uuid()],
        'only zeros' => [[$line => 0], (string) Str::uuid()],
        'empty' => [[], (string) Str::uuid()],
    };

    expect(fn () => $this->receive->handle($this->order, $quantities, $key))
        ->toThrow(InvalidPurchaseOrder::class, $message);
})->with([
    ['no key', 'UUID'],
    ['negative', 'positive'],
    ['only zeros', 'at least one line'],
    ['empty', 'at least one line'],
]);

it('receives outside of a request, with no user in context', function () {
    $order = PurchaseOrder::query()->findOrFail($this->order->id);
    $lines = receiptLines($this, [$this->fita->id => 4]);

    Auth::forgetUser();

    $this->receive->handle($order, $lines, (string) Str::uuid());

    expect($order->status)->toBe(PurchaseOrderStatus::PartiallyReceived);

    $this->actingAs($this->operator);

    expect($this->ledger->balance($this->fita, $this->warehouse))->toBe(4);
});
