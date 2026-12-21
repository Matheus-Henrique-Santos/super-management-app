<?php

use App\Actions\Catalog\SyncProductSuppliers;
use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Actions\Purchasing\ReceivePurchaseOrder;
use App\Actions\Purchasing\SubmitPurchaseOrder;
use App\Enums\PurchaseOrderStatus;
use App\Inventory\StockLedger;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Panel\DashboardMetrics;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->owner = User::factory()->for($this->tenant)->owner()->create(['name' => 'Olga Dona']);
    $this->actingAs($this->owner);

    $this->matriz = Warehouse::factory()->for($this->tenant)->create(['code' => 'MATRIZ']);
    $this->loja = Warehouse::factory()->for($this->tenant)->create(['code' => 'LOJA']);
    $this->barato = Supplier::factory()->for($this->tenant)->create();
    $this->caro = Supplier::factory()->for($this->tenant)->create();
    $this->ledger = app(StockLedger::class);
});

/**
 * Fixture used by the number checks:
 * - CX-40: 10 in MATRIZ + 5 in LOJA, costs 3,00 and 2,50 → 15 × 2,50 = 37,50
 * - FITA: 3 in MATRIZ, minimum 10, cost 1,00 → 3,00; below minimum in both warehouses, zero in LOJA
 * - AVULSO: 4 in LOJA, no supplier → left out of the value
 * - LIXO: deleted, minimum 99 → ignored by the shortage count
 */
function dashboardFixture(object $test): void
{
    $caixa = Product::factory()->for($test->tenant)->create(['sku' => 'CX-40', 'min_stock' => 0]);
    $fita = Product::factory()->for($test->tenant)->create(['sku' => 'FITA', 'min_stock' => 10, 'max_stock' => 50]);
    $avulso = Product::factory()->for($test->tenant)->create(['sku' => 'AVULSO', 'min_stock' => 0]);
    Product::factory()->for($test->tenant)->create(['sku' => 'LIXO', 'min_stock' => 99, 'max_stock' => 100])->delete();

    $sync = app(SyncProductSuppliers::class);
    $sync->handle($caixa, [
        $test->caro->id => ['cost' => Money::parse('3,00'), 'lead_time_days' => 1],
        $test->barato->id => ['cost' => Money::parse('2,50'), 'lead_time_days' => 5],
    ]);
    $sync->handle($fita, [$test->barato->id => ['cost' => Money::parse('1,00'), 'lead_time_days' => 2]]);

    $test->ledger->receive($caixa, $test->matriz, 10);
    $test->ledger->receive($caixa, $test->loja, 5);
    $test->ledger->receive($fita, $test->matriz, 3);
    $test->ledger->receive($avulso, $test->loja, 4);

    $test->caixa = $caixa;
    $test->fita = $fita;
}

it('values the stock at the cheapest supplier cost and flags what has no cost', function () {
    dashboardFixture($this);

    $snapshot = app(DashboardMetrics::class)->for($this->tenant->id);

    expect($snapshot->stockValue)->toEqual(Money::parse('40,50'))
        ->and($snapshot->stockUnits)->toBe(22)
        ->and($snapshot->unpricedProducts)->toBe(1)
        ->and($snapshot->belowMinimum)->toBe(2)
        ->and($snapshot->outOfStock)->toBe(1);
});

it('ignores costs of suppliers in the trash', function () {
    dashboardFixture($this);
    $this->barato->delete();

    expect(app(DashboardMetrics::class)->for($this->tenant->id)->stockValue)->toEqual(Money::parse('45,00'))
        ->and(app(DashboardMetrics::class)->for($this->tenant->id)->unpricedProducts)->toBe(2);
});

it('sums what is still to be delivered on open orders and counts the late ones', function () {
    dashboardFixture($this);
    $create = app(CreatePurchaseOrder::class);
    $submit = app(SubmitPurchaseOrder::class);

    // 20 × 2,50 ordered, 8 received → 12 × 2,50 = 30,00 pending, due yesterday
    $late = $submit->handle($create->handle($this->barato, $this->matriz, [['product' => $this->caixa, 'quantity' => 20]], expectedOn: Carbon::parse('2026-03-09')));
    app(ReceivePurchaseOrder::class)->handle($late, [$late->items()->firstOrFail()->id => 8], (string) Str::uuid());

    // 10 × 1,00 pending, due tomorrow
    $submit->handle($create->handle($this->barato, $this->loja, [['product' => $this->fita, 'quantity' => 10]], expectedOn: Carbon::parse('2026-03-11')));

    // drafts are not open orders
    $create->handle($this->barato, $this->loja, [['product' => $this->fita, 'quantity' => 99]]);

    $snapshot = app(DashboardMetrics::class)->for($this->tenant->id, Carbon::parse('2026-03-10'));

    expect($snapshot->openOrders)->toBe(2)
        ->and($snapshot->openOrdersValue)->toEqual(Money::parse('40,00'))
        ->and($snapshot->overdueOrders)->toBe(1)
        ->and($snapshot->draftOrders)->toBe(1);
});

it('never counts other companies', function () {
    dashboardFixture($this);
    $other = Tenant::factory()->create();
    app(CurrentTenant::class)->runAs($other, function () use ($other): void {
        $warehouse = Warehouse::factory()->for($other)->create();
        $product = Product::factory()->for($other)->create(['min_stock' => 5, 'max_stock' => 9]);
        $this->ledger->receive($product, $warehouse, 1);
        PurchaseOrder::factory()->for($other)->status(PurchaseOrderStatus::Submitted)->create();
    });

    $snapshot = app(DashboardMetrics::class)->for($this->tenant->id);

    expect($snapshot->stockUnits)->toBe(22)
        ->and($snapshot->belowMinimum)->toBe(2)
        ->and($snapshot->openOrders)->toBe(0);
});

it('shows the figures and the latest activity to owners', function () {
    dashboardFixture($this);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Valor do estoque')
        ->assertSee(Money::parse('40,50')->format())
        ->assertSee('1 produto em estoque sem custo de fornecedor ficou fora do valor.')
        ->assertSee('Itens abaixo do mínimo')
        ->assertSee('Últimas atividades')
        ->assertSee('Olga Dona criou produto')
        ->assertSee(route('audit.index'), escape: false);
});

it('keeps the activity feed away from managers and operators', function (string $role) {
    dashboardFixture($this);

    $this->actingAs(User::factory()->for($this->tenant)->{$role}()->create())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Valor do estoque')
        ->assertDontSee('Últimas atividades')
        ->assertDontSee(route('audit.index'), escape: false);
})->with(['manager', 'operator']);

it('runs the same number of queries however big the catalog is', function () {
    $queriesFor = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('dashboard'))->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };

    dashboardFixture($this);
    $queriesFor(); // warm-up: the first request also resolves things cached for the rest of the test
    $small = $queriesFor();

    foreach (range(1, 15) as $i) {
        $product = Product::factory()->for($this->tenant)->create(['min_stock' => 5, 'max_stock' => 10]);
        app(SyncProductSuppliers::class)->handle($product, [$this->barato->id => ['cost' => Money::parse('1,00'), 'lead_time_days' => 1]]);
        $this->ledger->receive($product, $this->matriz, $i);
    }

    expect($queriesFor())->toBe($small);
});

it('counts an order due today as on time until midnight in Brasília', function () {
    dashboardFixture($this);
    $create = app(CreatePurchaseOrder::class);
    $submit = app(SubmitPurchaseOrder::class);

    // 22:30 in Brasília is already 01:30 of the next day in UTC.
    $this->travelTo(Carbon::parse('2026-03-10 22:30', 'America/Sao_Paulo'));

    $submit->handle($create->handle($this->barato, $this->matriz, [['product' => $this->caixa, 'quantity' => 1]], expectedOn: Carbon::parse('2026-03-10')));
    $submit->handle($create->handle($this->barato, $this->loja, [['product' => $this->fita, 'quantity' => 1]], expectedOn: Carbon::parse('2026-03-09')));

    expect(app(DashboardMetrics::class)->for($this->tenant->id)->overdueOrders)->toBe(1);
});

it('still opens when the stock is worth more than anyone can type', function () {
    $item = Product::factory()->for($this->tenant)->create(['min_stock' => 0]);
    app(SyncProductSuppliers::class)->handle($item, [
        $this->barato->id => ['cost' => Money::fromCents(Money::MAX_UNIT_CENTS), 'lead_time_days' => 1],
    ]);

    $this->ledger->receive($item, $this->matriz, 1_000_000);
    $this->ledger->receive($item, $this->matriz, 1_000_000);

    $this->get(route('dashboard'))->assertOk()->assertSee('R$ 20.000.000.000.000,00');
});
