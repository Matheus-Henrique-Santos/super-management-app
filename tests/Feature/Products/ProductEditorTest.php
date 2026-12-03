<?php

use App\Enums\ProductUnit;
use App\Enums\TenantRole;
use App\Livewire\Products\ProductEditor;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->owner = User::factory()->for($this->tenant)->owner()->create();
});

function fillProductForm(mixed $component, array $overrides = []): mixed
{
    $fields = array_merge([
        'sku' => ' cx-40 ',
        'name' => '  Caixa de papelão 40x30 ',
        'description' => 'Parede dupla',
        'unit' => 'cx',
        'price' => '1.234,56',
        'minStock' => '10',
        'maxStock' => '50',
        'lengthMm' => '400',
        'widthMm' => '300',
        'heightMm' => '',
        'weightG' => '850',
    ], $overrides);

    foreach ($fields as $field => $value) {
        $component->set("form.{$field}", $value);
    }

    return $component;
}

function addSupplierTerms(mixed $component, int $index, Supplier|int $supplier, string $cost, string $leadTime, string $supplierSku = ''): mixed
{
    return $component->call('addSupplierLink')
        ->set("form.supplierLinks.{$index}.supplierId", (string) ($supplier instanceof Supplier ? $supplier->id : $supplier))
        ->set("form.supplierLinks.{$index}.cost", $cost)
        ->set("form.supplierLinks.{$index}.leadTimeDays", $leadTime)
        ->set("form.supplierLinks.{$index}.supplierSku", $supplierSku);
}

it('registers a product with its supplier terms in the current company', function () {
    $supplier = Supplier::factory()->for($this->tenant)->create();

    $component = fillProductForm(Livewire::actingAs($this->owner)->test(ProductEditor::class));
    addSupplierTerms($component, 0, $supplier, '9,90', '7', 'PA-1')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('products.index'));

    $product = Product::sole();
    $terms = $product->suppliers()->sole()->terms;

    expect($product->tenant_id)->toBe($this->tenant->id)
        ->and($product->sku)->toBe('CX-40')
        ->and($product->name)->toBe('Caixa de papelão 40x30')
        ->and($product->unit)->toBe(ProductUnit::Box)
        ->and($product->price_cents)->toBe(123456)
        ->and($product->min_stock)->toBe(10)
        ->and($product->max_stock)->toBe(50)
        ->and($product->length_mm)->toBe(400)
        ->and($product->height_mm)->toBeNull()
        ->and($product->weight_g)->toBe(850)
        ->and($terms->cost_cents)->toBe(990)
        ->and($terms->lead_time_days)->toBe(7)
        ->and($terms->supplier_sku)->toBe('PA-1')
        ->and(session('status'))->toBe('Produto "Caixa de papelão 40x30" cadastrado.');
});

it('validates the form', function (string $field, string $value) {
    fillProductForm(Livewire::actingAs($this->owner)->test(ProductEditor::class), [$field => $value])
        ->call('save')
        ->assertHasErrors("form.{$field}")
        ->assertNoRedirect();

    expect(Product::count())->toBe(0);
})->with([
    'missing SKU' => ['sku', '  '],
    'SKU with symbols' => ['sku', 'CX/40'],
    'missing name' => ['name', ''],
    'unknown unit' => ['unit', 'ton'],
    'missing price' => ['price', ''],
    'price with three decimals' => ['price', '12,345'],
    'negative price' => ['price', '-1,00'],
    'fractional minimum' => ['minStock', '1,5'],
    'negative minimum' => ['minStock', '-1'],
    'maximum below minimum' => ['maxStock', '9'],
    'zero length' => ['lengthMm', '0'],
]);

it('accepts a product without maximum stock or dimensions', function () {
    fillProductForm(Livewire::actingAs($this->owner)->test(ProductEditor::class), [
        'maxStock' => '', 'lengthMm' => '', 'widthMm' => '', 'weightG' => '', 'description' => '',
    ])->call('save')->assertHasNoErrors();

    $product = Product::sole();

    expect($product->max_stock)->toBeNull()
        ->and($product->length_mm)->toBeNull()
        ->and($product->description)->toBeNull();
});

it('accepts a maximum equal to the minimum', function () {
    fillProductForm(Livewire::actingAs($this->owner)->test(ProductEditor::class), ['minStock' => '10', 'maxStock' => '10'])
        ->call('save')
        ->assertHasNoErrors();
});

it('rejects a SKU already used in the company, even in the trash', function (bool $trashed) {
    $existing = Product::factory()->for($this->tenant)->create(['sku' => 'CX-40']);

    if ($trashed) {
        $existing->delete();
    }

    fillProductForm(Livewire::actingAs($this->owner)->test(ProductEditor::class))
        ->call('save')
        ->assertHasErrors(['form.sku'])
        ->assertSee('restaure-o na lixeira');

    expect(Product::withTrashed()->count())->toBe(1);
})->with(['active' => false, 'trashed' => true]);

it('accepts a SKU that only another company uses', function () {
    Product::factory()->create(['sku' => 'CX-40']);

    fillProductForm(Livewire::actingAs($this->owner)->test(ProductEditor::class))
        ->call('save')
        ->assertHasNoErrors();

    expect(Product::withoutTenancy()->where('sku', 'CX-40')->count())->toBe(2);
});

it('rejects a supplier of another company without saving anything', function () {
    $foreign = Supplier::factory()->create();

    $component = fillProductForm(Livewire::actingAs($this->owner)->test(ProductEditor::class));
    addSupplierTerms($component, 0, $foreign, '9,90', '7')
        ->call('save')
        ->assertHasErrors(['form.supplierLinks.0.supplierId'])
        ->assertSee('Escolha um fornecedor ativo da sua empresa.');

    expect(Product::count())->toBe(0)
        ->and(DB::table('product_supplier')->count())->toBe(0);
});

it('rejects trashed suppliers and repeated suppliers', function () {
    $trashed = Supplier::factory()->for($this->tenant)->create();
    $trashed->delete();
    $active = Supplier::factory()->for($this->tenant)->create();

    $component = fillProductForm(Livewire::actingAs($this->owner)->test(ProductEditor::class));
    addSupplierTerms($component, 0, $trashed, '1,00', '1');
    addSupplierTerms($component, 1, $active, '1,00', '1');
    addSupplierTerms($component, 2, $active, '2,00', '2')
        ->call('save')
        ->assertHasErrors(['form.supplierLinks.0.supplierId', 'form.supplierLinks.2.supplierId']);

    expect(Product::count())->toBe(0);
});

it('validates cost and lead time of each supplier', function (string $cost, string $leadTime, string $field) {
    $supplier = Supplier::factory()->for($this->tenant)->create();

    $component = fillProductForm(Livewire::actingAs($this->owner)->test(ProductEditor::class));
    addSupplierTerms($component, 0, $supplier, $cost, $leadTime)
        ->call('save')
        ->assertHasErrors(["form.supplierLinks.0.{$field}"]);
})->with([
    'missing cost' => ['', '5', 'cost'],
    'invalid cost' => ['dez', '5', 'cost'],
    'missing lead time' => ['1,00', '', 'leadTimeDays'],
    'lead time over a year' => ['1,00', '366', 'leadTimeDays'],
]);

it('loads, edits and removes supplier terms', function () {
    [$kept, $removed] = Supplier::factory()->for($this->tenant)->count(2)->create();
    $product = Product::factory()->for($this->tenant)->create(['sku' => 'CX-40', 'price_cents' => 1990]);
    $product->suppliers()->attach([
        $kept->id => ['cost_cents' => 1000, 'lead_time_days' => 5],
        $removed->id => ['cost_cents' => 1200, 'lead_time_days' => 2],
    ]);

    $component = Livewire::actingAs($this->owner)
        ->test(ProductEditor::class, ['product' => $product])
        ->assertSet('form.sku', 'CX-40')
        ->assertSet('form.price', '19,90')
        ->assertCount('form.supplierLinks', 2);

    $removedIndex = collect($component->get('form.supplierLinks'))->search(fn (array $link) => $link['supplierId'] === (string) $removed->id);
    $component->call('removeSupplierLink', $removedIndex);

    $component->set('form.supplierLinks.0.cost', '10,50')
        ->set('form.name', 'Caixa reforçada')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('products.index'));

    $product->refresh();

    expect($product->name)->toBe('Caixa reforçada')
        ->and($product->suppliers()->pluck('suppliers.id')->all())->toBe([$kept->id])
        ->and($product->suppliers()->sole()->terms->cost_cents)->toBe(1050)
        ->and(Product::count())->toBe(1)
        ->and(session('status'))->toBe('Produto "Caixa reforçada" atualizado.');
});

it('forbids operators from creating or editing', function () {
    $operator = User::factory()->for($this->tenant)->operator()->create();
    $product = Product::factory()->for($this->tenant)->create();

    Livewire::actingAs($operator)->test(ProductEditor::class)->assertForbidden();
    Livewire::actingAs($operator)->test(ProductEditor::class, ['product' => $product])->assertForbidden();
});

it('re-checks permissions when saving', function () {
    $manager = User::factory()->for($this->tenant)->manager()->create();

    $component = fillProductForm(Livewire::actingAs($manager)->test(ProductEditor::class));

    $manager->forceFill(['role' => TenantRole::Operator])->save();

    $component->call('save')->assertForbidden();

    expect(Product::count())->toBe(0);
});
