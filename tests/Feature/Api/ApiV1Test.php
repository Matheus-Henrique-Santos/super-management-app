<?php

use App\Actions\Catalog\SyncProductSuppliers;
use App\Actions\Purchasing\CreatePurchaseOrder;
use App\Enums\PurchaseOrderStatus;
use App\Http\Requests\Api\StorePurchaseOrderRequest;
use App\Inventory\StockLedger;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/*
| Every test authenticates with a real token in the Authorization header, the way
| an integration does. Data is created up front: once a request authenticates,
| the guard keeps that user for the rest of the test.
*/

function apiTokenFor(User $user, array $abilities): string
{
    return $user->createToken('Integração de teste', $abilities)->plainTextToken;
}

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->owner = User::factory()->for($this->tenant)->owner()->create();
    $this->supplier = Supplier::factory()->for($this->tenant)->create(['name' => 'Embalagens Sul Ltda']);
    $this->matriz = Warehouse::factory()->for($this->tenant)->create(['code' => 'MATRIZ']);
    $this->loja = Warehouse::factory()->for($this->tenant)->create(['code' => 'LOJA']);
    $this->caixa = Product::factory()->for($this->tenant)->create(['sku' => 'CX-40', 'name' => 'Caixa 40x30', 'min_stock' => 10, 'max_stock' => 100]);
    $this->fita = Product::factory()->for($this->tenant)->create(['sku' => 'FITA-48', 'name' => 'Fita adesiva', 'min_stock' => 5, 'max_stock' => 100]);

    $this->otherTenant = Tenant::factory()->create();
    $this->otherOwner = User::factory()->for($this->otherTenant)->owner()->create();
    $this->foreignSupplier = Supplier::factory()->for($this->otherTenant)->create(['name' => 'Fornecedor Alheio']);
    $this->foreignWarehouse = Warehouse::factory()->for($this->otherTenant)->create(['code' => 'OUTRA']);
    $this->foreignProduct = Product::factory()->for($this->otherTenant)->create(['sku' => 'ALHEIO-1', 'name' => 'Produto alheio']);

    app(CurrentTenant::class)->runAs($this->tenant, function () {
        app(SyncProductSuppliers::class)->handle($this->caixa, [$this->supplier->id => ['cost' => Money::parse('3,90'), 'lead_time_days' => 5]]);

        $ledger = app(StockLedger::class);
        $ledger->receive($this->caixa, $this->matriz, 40);
        $ledger->receive($this->caixa, $this->loja, 4);
        $ledger->receive($this->fita, $this->matriz, 12);

        $this->order = app(CreatePurchaseOrder::class)->handle($this->supplier, $this->matriz, [
            ['product' => $this->caixa, 'quantity' => 10],
        ], $this->owner);
    });

    $this->foreignOrder = app(CurrentTenant::class)->runAs($this->otherTenant, function () {
        app(StockLedger::class)->receive($this->foreignProduct, $this->foreignWarehouse, 99);

        return app(CreatePurchaseOrder::class)->handle($this->foreignSupplier, $this->foreignWarehouse, [
            ['product' => $this->foreignProduct, 'quantity' => 1, 'unit_cost' => Money::parse('1,00')],
        ]);
    });
});

describe('authentication', function () {
    it('answers 401 in JSON without a token, even without an Accept header', function () {
        $this->get('/api/v1/products')
            ->assertUnauthorized()
            ->assertExactJson(['message' => 'Token ausente, inválido ou expirado.']);
    });

    it('rejects unknown, revoked and expired tokens', function (string $case) {
        $plain = match ($case) {
            'unknown' => '999|sg_nao_existe',
            'revoked' => tap(apiTokenFor($this->owner, ['catalog:read']), fn () => PersonalAccessToken::query()->delete()),
            'expired' => tap(apiTokenFor($this->owner, ['catalog:read']), fn () => PersonalAccessToken::query()->update(['expires_at' => now()->subMinute()])),
        };

        $this->withToken($plain)->getJson('/api/v1/products')->assertUnauthorized();
    })->with(['unknown', 'revoked', 'expired']);

    it('ignores the browser session: the API only accepts tokens', function () {
        $this->actingAs($this->owner)->getJson('/api/v1/products')->assertUnauthorized();
    });

    it('answers 403 when the token lacks the ability of the route', function (string $method, string $uri) {
        $this->withToken(apiTokenFor($this->owner, ['stock:read']))
            ->json($method, $uri)
            ->assertForbidden();
    })->with([
        ['GET', '/api/v1/products'],
        ['GET', '/api/v1/suppliers'],
        ['GET', '/api/v1/purchase-orders'],
        ['POST', '/api/v1/purchase-orders'],
    ]);

    it('records when a token was last used', function () {
        $this->withToken(apiTokenFor($this->owner, ['stock:read']))->getJson('/api/v1/warehouses')->assertOk();

        expect(PersonalAccessToken::query()->sole()->last_used_at)->not->toBeNull();
    });

    it('limits each token to 60 requests per minute', function () {
        $token = apiTokenFor($this->owner, ['stock:read']);

        for ($i = 0; $i < 60; $i++) {
            $this->withToken($token)->getJson('/api/v1/warehouses')->assertOk();
        }

        $this->withToken($token)->getJson('/api/v1/warehouses')
            ->assertTooManyRequests()
            ->assertHeader('Retry-After');
    });
});

describe('catalog', function () {
    it('lists only the products of the token company, paginated by SKU', function () {
        $this->withToken(apiTokenFor($this->owner, ['catalog:read']))
            ->getJson('/api/v1/products?per_page=500')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 100)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.sku', 'CX-40')
            ->assertJsonPath('data.0.price.cents', $this->caixa->price_cents)
            ->assertJsonPath('data.1.sku', 'FITA-48')
            ->assertJsonMissing(['sku' => 'ALHEIO-1']);
    });

    it('searches products by name or SKU', function () {
        $this->withToken(apiTokenFor($this->owner, ['catalog:read']))
            ->getJson('/api/v1/products?search=fita')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.sku', 'FITA-48');
    });

    it('shows a product with its supplier costs', function () {
        $this->withToken(apiTokenFor($this->owner, ['catalog:read']))
            ->getJson("/api/v1/products/{$this->caixa->id}")
            ->assertOk()
            ->assertJsonPath('data.suppliers.0.id', $this->supplier->id)
            ->assertJsonPath('data.suppliers.0.cost', ['cents' => 390, 'formatted' => 'R$ 3,90'])
            ->assertJsonPath('data.suppliers.0.lead_time_days', 5);
    });

    it('answers 404 for products and suppliers of another company', function () {
        $token = apiTokenFor($this->owner, ['catalog:read']);

        $this->withToken($token)->getJson("/api/v1/products/{$this->foreignProduct->id}")->assertNotFound();
        $this->withToken($token)->getJson("/api/v1/suppliers/{$this->foreignSupplier->id}")->assertNotFound();
    });

    it('lists suppliers of the token company', function () {
        $this->withToken(apiTokenFor($this->owner, ['catalog:read']))
            ->getJson('/api/v1/suppliers')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Embalagens Sul Ltda')
            ->assertJsonPath('data.0.cnpj', $this->supplier->cnpj->formatted());
    });
});

describe('stock', function () {
    it('lists balances per warehouse of the token company', function () {
        $this->withToken(apiTokenFor($this->owner, ['stock:read']))
            ->getJson('/api/v1/stock-levels')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonMissing(['quantity' => 99]);
    });

    it('filters balances by warehouse and by shortage', function () {
        $token = apiTokenFor($this->owner, ['stock:read']);

        $this->withToken($token)
            ->getJson("/api/v1/stock-levels?warehouse_id={$this->matriz->id}")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->withToken($token)
            ->getJson('/api/v1/stock-levels?below_minimum=1')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.warehouse.code', 'LOJA')
            ->assertJsonPath('data.0.product.sku', 'CX-40')
            ->assertJsonPath('data.0.quantity', 4)
            ->assertJsonPath('data.0.below_minimum', true)
            ->assertJsonPath('data.1.product.sku', 'FITA-48')
            ->assertJsonPath('data.1.quantity', 0);
    });

    it('reports shortages of products that never moved and leaves deleted ones out', function () {
        $never = Product::factory()->for($this->tenant)->create(['sku' => 'NOVO', 'min_stock' => 20, 'max_stock' => 40]);
        $this->caixa->delete();

        $response = $this->withToken(apiTokenFor($this->owner, ['stock:read']))
            ->getJson('/api/v1/stock-levels?below_minimum=1&per_page=2')
            ->assertOk()
            // FITA-48 has no balance in LOJA; NOVO has none anywhere.
            ->assertJsonPath('meta.total', 3)
            ->assertJsonCount(2, 'data')
            ->assertJsonMissing(['sku' => 'CX-40'])
            ->assertJsonMissing(['sku' => 'ALHEIO-1']);

        expect($response->json('data.0.quantity'))->toBe(0)
            ->and($response->json('data.0.below_minimum'))->toBeTrue()
            ->and($response->json('data.0.updated_at'))->toBeNull();

        $this->getJson("/api/v1/stock-levels?below_minimum=1&product_id={$never->id}&warehouse_id={$this->loja->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.product.sku', 'NOVO')
            ->assertJsonPath('data.0.warehouse.code', 'LOJA');
    });

    it('lists warehouses', function () {
        $this->withToken(apiTokenFor($this->owner, ['stock:read']))
            ->getJson('/api/v1/warehouses')
            ->assertOk()
            ->assertJsonPath('data.0.code', 'LOJA')
            ->assertJsonPath('data.1.code', 'MATRIZ')
            ->assertJsonMissing(['code' => 'OUTRA']);
    });
});

describe('purchase orders', function () {
    it('lists and shows orders of the token company with their lines', function () {
        $token = apiTokenFor($this->owner, ['purchasing:read']);

        $this->withToken($token)
            ->getJson('/api/v1/purchase-orders?status=draft')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.code', $this->order->code())
            ->assertJsonPath('data.0.total.cents', 3900);

        $this->withToken($token)
            ->getJson("/api/v1/purchase-orders/{$this->order->id}")
            ->assertOk()
            ->assertJsonPath('data.status.code', 'draft')
            ->assertJsonPath('data.items.0.product.sku', 'CX-40')
            ->assertJsonPath('data.items.0.unit_cost.cents', 390);

        $this->withToken($token)->getJson("/api/v1/purchase-orders/{$this->foreignOrder->id}")->assertNotFound();
    });

    it('rejects an unknown status filter', function () {
        $this->withToken(apiTokenFor($this->owner, ['purchasing:read']))
            ->getJson('/api/v1/purchase-orders?status=shipped')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('status');
    });

    it('creates a draft, taking the registered cost when none is given', function () {
        $response = $this->withToken(apiTokenFor($this->owner, ['purchasing:write']))
            ->postJson('/api/v1/purchase-orders', [
                'supplier_id' => $this->supplier->id,
                'warehouse_id' => $this->loja->id,
                'expected_on' => now()->addWeek()->toDateString(),
                'notes' => 'Pedido do ERP',
                'items' => [
                    ['product_id' => $this->caixa->id, 'quantity' => 20],
                    ['product_id' => $this->fita->id, 'quantity' => 3, 'unit_cost_cents' => 740],
                ],
            ]);

        $order = PurchaseOrder::withoutTenancy()->latest('id')->firstOrFail();

        $response->assertCreated()
            ->assertHeader('Location', route('api.v1.purchase-orders.show', $order))
            ->assertJsonPath('data.status.code', 'draft')
            ->assertJsonPath('data.warehouse.code', 'LOJA')
            ->assertJsonPath('data.items.0.unit_cost.cents', 390)
            ->assertJsonPath('data.items.1.unit_cost.cents', 740)
            ->assertJsonPath('data.total.cents', 20 * 390 + 3 * 740);

        expect($order->tenant_id)->toBe($this->tenant->id)
            ->and($order->status)->toBe(PurchaseOrderStatus::Draft)
            ->and($order->created_by)->toBe($this->owner->id)
            ->and($order->number)->toBe($this->order->number + 1);
    });

    it('refuses suppliers, warehouses and products of another company', function () {
        $this->withToken(apiTokenFor($this->owner, ['purchasing:write']))
            ->postJson('/api/v1/purchase-orders', [
                'supplier_id' => $this->foreignSupplier->id,
                'warehouse_id' => $this->foreignWarehouse->id,
                'items' => [['product_id' => $this->foreignProduct->id, 'quantity' => 1, 'unit_cost_cents' => 100]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['supplier_id', 'warehouse_id', 'items.0.product_id']);

        expect(PurchaseOrder::withoutTenancy()->count())->toBe(2);
    });

    it('validates lines: cost known, one line per product, no unknown fields', function () {
        $this->withToken(apiTokenFor($this->owner, ['purchasing:write']))
            ->postJson('/api/v1/purchase-orders', [
                'supplier_id' => $this->supplier->id,
                'warehouse_id' => $this->matriz->id,
                'items' => [
                    ['product_id' => $this->fita->id, 'quantity' => 1],
                    ['product_id' => $this->caixa->id, 'quantity' => 1],
                    ['product_id' => $this->caixa->id, 'quantity' => 2],
                    ['product_id' => $this->caixa->id, 'quantity' => 0, 'discount' => 5],
                ],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'items.0.unit_cost_cents',
                'items.1.product_id',
                'items.3.quantity',
                'items.3',
            ]);
    });

    it('answers 422 and records nothing when the cost is absurd', function () {
        $this->withToken(apiTokenFor($this->owner, ['purchasing:write']))
            ->postJson('/api/v1/purchase-orders', [
                'supplier_id' => $this->supplier->id,
                'warehouse_id' => $this->matriz->id,
                'items' => [['product_id' => $this->fita->id, 'quantity' => 2, 'unit_cost_cents' => 789_123_456_789_500]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.unit_cost_cents']);

        expect(PurchaseOrder::withoutTenancy()->count())->toBe(2);
    });

    it('answers 422, not 500, when a product is deleted between validation and creation', function () {
        // Runs right after the form request validated the payload.
        app()->afterResolving(StorePurchaseOrderRequest::class, function () {
            DB::table('products')->where('id', $this->fita->id)->update(['deleted_at' => now()]);
        });

        $this->withToken(apiTokenFor($this->owner, ['purchasing:write']))
            ->postJson('/api/v1/purchase-orders', [
                'supplier_id' => $this->supplier->id,
                'warehouse_id' => $this->matriz->id,
                'items' => [['product_id' => $this->fita->id, 'quantity' => 1, 'unit_cost_cents' => 740]],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.items.0', 'O produto FITA-48 foi excluído e não pode ser pedido.');

        expect(PurchaseOrder::withoutTenancy()->count())->toBe(2);
    });

    it('answers 422 on warehouse_id when the warehouse is removed between validation and creation', function () {
        $empty = Warehouse::factory()->for($this->tenant)->create(['code' => 'VAZIA']);
        app()->afterResolving(StorePurchaseOrderRequest::class, function () use ($empty) {
            DB::table('warehouses')->where('id', $empty->id)->delete();
        });

        $this->withToken(apiTokenFor($this->owner, ['purchasing:write']))
            ->postJson('/api/v1/purchase-orders', [
                'supplier_id' => $this->supplier->id,
                'warehouse_id' => $empty->id,
                'items' => [['product_id' => $this->caixa->id, 'quantity' => 1]],
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.warehouse_id.0', 'Filial inexistente nesta empresa.');

        expect(PurchaseOrder::withoutTenancy()->count())->toBe(2);
    });

    it('answers 422 on supplier_id when the supplier is deleted between validation and creation', function () {
        app()->afterResolving(StorePurchaseOrderRequest::class, function () {
            DB::table('suppliers')->where('id', $this->supplier->id)->update(['deleted_at' => now()]);
        });

        $this->withToken(apiTokenFor($this->owner, ['purchasing:write']))
            ->postJson('/api/v1/purchase-orders', [
                'supplier_id' => $this->supplier->id,
                'warehouse_id' => $this->matriz->id,
                'items' => [['product_id' => $this->caixa->id, 'quantity' => 1]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('supplier_id');

        expect(PurchaseOrder::withoutTenancy()->count())->toBe(2);
    });

    it('still applies the role: an operator token cannot create orders', function () {
        $operator = User::factory()->for($this->tenant)->operator()->create();

        $this->withToken(apiTokenFor($operator, ['purchasing:write']))
            ->postJson('/api/v1/purchase-orders', [
                'supplier_id' => $this->supplier->id,
                'warehouse_id' => $this->matriz->id,
                'items' => [['product_id' => $this->caixa->id, 'quantity' => 1]],
            ])
            ->assertForbidden();
    });
});

describe('delivery forecast', function () {
    it('takes today in Brasília as the earliest forecast, also late at night', function () {
        // 22:30 in Brasília is already 01:30 of the next day in UTC.
        $this->travelTo(Carbon::parse('2026-03-10 22:30', 'America/Sao_Paulo'));
        $token = apiTokenFor($this->owner, ['purchasing:write']);
        $payload = fn (string $day) => [
            'supplier_id' => $this->supplier->id,
            'warehouse_id' => $this->matriz->id,
            'expected_on' => $day,
            'items' => [['product_id' => $this->caixa->id, 'quantity' => 1]],
        ];

        $this->withToken($token)->postJson('/api/v1/purchase-orders', $payload('2026-03-10'))
            ->assertCreated()
            ->assertJsonPath('data.expected_on', '2026-03-10');

        $this->withToken($token)->postJson('/api/v1/purchase-orders', $payload('2026-03-09'))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('expected_on');
    });
});
