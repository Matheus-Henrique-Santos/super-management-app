<?php

use App\Actions\Catalog\SupplierUnavailable;
use App\Actions\Catalog\SyncProductSuppliers;
use App\Enums\ProductUnit;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Support\Money;
use App\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->tenantA = Tenant::factory()->create();
    $this->tenantB = Tenant::factory()->create();
    $this->tenancy = app(CurrentTenant::class);
    $this->sync = app(SyncProductSuppliers::class);
});

function productAttributes(array $overrides = []): array
{
    return array_merge([
        'sku' => 'cx-papelao 40',
        'name' => 'Caixa de papelão 40x30',
        'unit' => ProductUnit::Box,
        'price_cents' => 1990,
        'min_stock' => 10,
        'max_stock' => 50,
    ], $overrides);
}

it('stores the SKU normalized, the price in cents and the unit as an enum', function () {
    $product = $this->tenancy->runAs($this->tenantA, fn () => Product::create(productAttributes()));

    $fresh = $product->fresh();

    expect(DB::table('products')->value('sku'))->toBe('CX-PAPELAO-40')
        ->and($fresh->unit)->toBe(ProductUnit::Box)
        ->and($fresh->price())->toEqual(Money::fromCents(1990))
        ->and($fresh->price()->format())->toBe('R$ 19,90')
        ->and($fresh->tenant_id)->toBe($this->tenantA->id);
});

it('keeps one SKU per company, trashed products included, but allows it in other companies', function () {
    $this->tenancy->runAs($this->tenantA, fn () => Product::create(productAttributes())->delete());
    $this->tenancy->runAs($this->tenantB, fn () => Product::create(productAttributes()));

    expect(Product::withoutTenancy()->withTrashed()->count())->toBe(2);

    $this->tenancy->runAs($this->tenantA, fn () => Product::create(productAttributes(['sku' => 'CX-PAPELAO-40'])));
})->throws(UniqueConstraintViolationException::class);

it('rejects a minimum stock above the maximum', function () {
    $this->tenancy->runAs($this->tenantA, fn () => Product::create(productAttributes(['min_stock' => 51, 'max_stock' => 50])));
})->throws(InvalidArgumentException::class, 'minimum stock');

it('allows a product without a maximum stock', function () {
    $product = $this->tenancy->runAs($this->tenantA, fn () => Product::create(productAttributes(['min_stock' => 5, 'max_stock' => null])));

    expect($product->fresh()->max_stock)->toBeNull()
        ->and($product->fresh()->min_stock)->toBe(5);
});

it('rejects SKUs with symbols the catalog does not accept', function (string $sku) {
    $this->tenancy->runAs($this->tenantA, fn () => Product::create(productAttributes(['sku' => $sku])));
})->throws(InvalidArgumentException::class, 'Invalid SKU')->with(['', 'ABC/123', '-ABC', str_repeat('A', 41)]);

it('enforces the stock and price rules in the database too', function (string $column, int $value) {
    $product = Product::factory()->for($this->tenantA)->create(['min_stock' => 10, 'max_stock' => 20]);

    expect(fn () => DB::table('products')->where('id', $product->id)->update([$column => $value]))
        ->toThrow(QueryException::class);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'CHECK constraints are created on PostgreSQL only')->with([
    'min above max' => ['min_stock', 21],
    'negative price' => ['price_cents', -1],
]);

it('keeps products of other companies out of reach', function () {
    $foreign = Product::factory()->for($this->tenantB)->create();

    $this->tenancy->runAs($this->tenantA, function () use ($foreign) {
        expect(Product::find($foreign->id))->toBeNull()
            ->and(Product::withTrashed()->count())->toBe(0);
    });
});

it('searches by name or SKU', function () {
    Product::factory()->for($this->tenantA)->create(['name' => 'Fita adesiva transparente', 'sku' => 'FITA-48']);
    Product::factory()->for($this->tenantA)->create(['name' => 'Caixa de papelão', 'sku' => 'CX-40']);

    $this->tenancy->runAs($this->tenantA, function () {
        $search = fn (string $term) => Product::query()->search($term)->orderBy('name')->pluck('name')->all();

        expect($search('adesiva'))->toBe(['Fita adesiva transparente'])
            ->and($search('cx-4'))->toBe(['Caixa de papelão'])
            ->and($search('100%'))->toBe([])
            ->and($search(' '))->toHaveCount(2);
    });
});

it('records cost and lead time per supplier', function () {
    $product = Product::factory()->for($this->tenantA)->create();
    [$cheap, $fast] = Supplier::factory()->for($this->tenantA)->count(2)->create();

    $this->tenancy->runAs($this->tenantA, fn () => $this->sync->handle($product, [
        $cheap->id => ['cost' => Money::parse('12,00'), 'lead_time_days' => 10, 'supplier_sku' => 'PA-778'],
        $fast->id => ['cost' => Money::parse('14,50'), 'lead_time_days' => 2],
    ]));

    $terms = $this->tenancy->runAs($this->tenantA, fn () => $product->suppliers()->orderBy('lead_time_days')->get());

    expect($terms)->toHaveCount(2)
        ->and($terms[0]->id)->toBe($fast->id)
        ->and($terms[0]->terms->cost()->format())->toBe('R$ 14,50')
        ->and($terms[0]->terms->supplier_sku)->toBeNull()
        ->and($terms[1]->terms->cost_cents)->toBe(1200)
        ->and($terms[1]->terms->lead_time_days)->toBe(10)
        ->and($terms[1]->terms->supplier_sku)->toBe('PA-778');
});

it('updates and removes supplier terms on a new sync', function () {
    $product = Product::factory()->for($this->tenantA)->create();
    [$kept, $removed] = Supplier::factory()->for($this->tenantA)->count(2)->create();

    $this->tenancy->runAs($this->tenantA, function () use ($product, $kept, $removed) {
        $this->sync->handle($product, [
            $kept->id => ['cost' => Money::fromCents(1000), 'lead_time_days' => 5],
            $removed->id => ['cost' => Money::fromCents(900), 'lead_time_days' => 7],
        ]);
        $this->sync->handle($product, [$kept->id => ['cost' => Money::fromCents(1100), 'lead_time_days' => 4]]);
    });

    $rows = DB::table('product_supplier')->get(['supplier_id', 'cost_cents', 'lead_time_days'])
        ->map(fn ($row) => array_map('intval', (array) $row))
        ->all();

    expect($rows)->toBe([['supplier_id' => $kept->id, 'cost_cents' => 1100, 'lead_time_days' => 4]]);
});

it('keeps the terms of a trashed supplier so restoring it brings them back', function () {
    $product = Product::factory()->for($this->tenantA)->create();
    [$active, $trashed] = Supplier::factory()->for($this->tenantA)->count(2)->create();

    $this->tenancy->runAs($this->tenantA, function () use ($product, $active, $trashed) {
        $this->sync->handle($product, [
            $active->id => ['cost' => Money::fromCents(1000), 'lead_time_days' => 5],
            $trashed->id => ['cost' => Money::fromCents(900), 'lead_time_days' => 7],
        ]);

        $trashed->delete();
        expect($product->suppliers()->pluck('suppliers.id')->all())->toBe([$active->id]);

        $this->sync->handle($product, [$active->id => ['cost' => Money::fromCents(1000), 'lead_time_days' => 3]]);

        $trashed->restore();
        expect($product->suppliers()->count())->toBe(2);
    });
});

it('refuses to link a supplier of another company', function () {
    $product = Product::factory()->for($this->tenantA)->create();
    $foreign = Supplier::factory()->for($this->tenantB)->create();

    try {
        $this->tenancy->runAs($this->tenantA, fn () => $this->sync->handle($product, [
            $foreign->id => ['cost' => Money::fromCents(100), 'lead_time_days' => 1],
        ]));
        $this->fail('Expected SupplierUnavailable');
    } catch (SupplierUnavailable $exception) {
        expect($exception->getMessage())->toContain((string) $foreign->id);
    }

    expect(DB::table('product_supplier')->count())->toBe(0);
});

it('refuses trashed or nonexistent suppliers', function () {
    $product = Product::factory()->for($this->tenantA)->create();
    $trashed = Supplier::factory()->for($this->tenantA)->create();
    $trashed->delete();

    $this->tenancy->runAs($this->tenantA, fn () => $this->sync->handle($product, [
        $trashed->id => ['cost' => Money::fromCents(100), 'lead_time_days' => 1],
        999_999 => ['cost' => Money::fromCents(100), 'lead_time_days' => 1],
    ]));
})->throws(SupplierUnavailable::class);
