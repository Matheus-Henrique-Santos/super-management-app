<?php

use App\Actions\Catalog\StartProductImport;
use App\Catalog\Import\InvalidProductCsv;
use App\Catalog\Import\ProductRowValidator;
use App\Enums\ProductImportStatus;
use App\Enums\ProductUnit;
use App\Jobs\ImportProductRows;
use App\Models\Product;
use App\Models\ProductImport;
use App\Models\Tenant;
use App\Models\User;
use App\Tenancy\CurrentTenant;
use Illuminate\Bus\PendingBatch;
use Illuminate\Support\Facades\Bus;

const PRODUCT_CSV_HEADER = "sku,nome,unidade,preco,estoque_minimo,estoque_maximo\n";

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->owner = User::factory()->for($this->tenant)->owner()->create();
    $this->actingAs($this->owner);
});

function importProductCsv(User $user, string $body): ProductImport
{
    $path = (string) tempnam(sys_get_temp_dir(), 'products-csv');
    file_put_contents($path, PRODUCT_CSV_HEADER.$body);

    return app(StartProductImport::class)->handle($user, $path, 'produtos.csv')->refresh();
}

it('queues the rows as a batch of chunks of 100 lines', function () {
    Bus::fake();

    $body = '';
    foreach (range(1, 250) as $i) {
        $body .= "P-{$i},Produto {$i},un,\"1,00\",0,\n";
    }

    $import = importProductCsv($this->owner, $body);

    Bus::assertBatched(function (PendingBatch $batch) use ($import): bool {
        $sizes = $batch->jobs->map(fn (ImportProductRows $job): int => count($job->rows))->all();

        return $batch->name === "product-import:{$import->id}"
            && $sizes === [100, 100, 50]
            && $batch->jobs->every(fn (ImportProductRows $job): bool => $job->tenantId === $this->tenant->id)
            && array_key_first($batch->jobs->first()->rows) === 2;
    });

    expect($import)
        ->status->toBe(ProductImportStatus::Queued)
        ->total_rows->toBe(250)
        ->processed_rows->toBe(0)
        ->user_id->toBe($this->owner->id);
});

it('creates valid rows and records every invalid line without stopping the import', function () {
    $import = importProductCsv($this->owner,
        "cx-1,Caixa,cx,\"12,50\",5,20\n".
        ",Sem SKU,un,1,0,\n".
        "LT-2,Lata,pacote,abc,0,\n".
        "SB-3,Sabão,kg,\"3,90\",,\n"
    );

    expect($import)
        ->status->toBe(ProductImportStatus::Completed)
        ->finished_at->not->toBeNull()
        ->batch_id->not->toBeNull()
        ->total_rows->toBe(4)
        ->processed_rows->toBe(4)
        ->created_count->toBe(2)
        ->updated_count->toBe(0)
        ->failed_count->toBe(2)
        ->progressPercent()->toBe(100);

    expect(Product::query()->orderBy('sku')->pluck('price_cents', 'sku')->all())->toBe(['CX-1' => 1250, 'SB-3' => 390]);

    expect($import->errors()->orderBy('line')->orderBy('field')->get(['line', 'field'])->toArray())->toBe([
        ['line' => 3, 'field' => 'sku'],
        ['line' => 4, 'field' => 'preco'],
        ['line' => 4, 'field' => 'unidade'],
    ]);
});

it('updates products by SKU instead of duplicating them, keeping what the CSV does not carry', function () {
    $product = Product::factory()->for($this->tenant)->create([
        'sku' => 'CX-40', 'name' => 'Nome antigo', 'unit' => ProductUnit::Unit,
        'price_cents' => 100, 'min_stock' => 0, 'max_stock' => null, 'description' => 'Parede dupla', 'weight_g' => 850,
    ]);

    $import = importProductCsv($this->owner, "cx 40,Caixa 40x30,cx,\"2,00\",10,30\n");

    expect($import)->created_count->toBe(0)->updated_count->toBe(1)->failed_count->toBe(0)
        ->and(Product::query()->count())->toBe(1)
        ->and($product->refresh())
        ->name->toBe('Caixa 40x30')
        ->unit->toBe(ProductUnit::Box)
        ->price_cents->toBe(200)
        ->min_stock->toBe(10)
        ->max_stock->toBe(30)
        ->description->toBe('Parede dupla')
        ->weight_g->toBe(850);
});

it('never touches another company that uses the same SKU', function () {
    $other = Tenant::factory()->create();
    $theirs = app(CurrentTenant::class)->runAs($other, fn () => Product::factory()->for($other)->create([
        'sku' => 'CX-1', 'name' => 'Deles', 'price_cents' => 999,
    ]));

    $import = importProductCsv($this->owner, "CX-1,Nosso,un,\"1,00\",0,\n");

    expect($import->created_count)->toBe(1)
        ->and($theirs->refresh())->name->toBe('Deles')->price_cents->toBe(999)
        ->and(Product::withoutTenancy()->where('sku', 'CX-1')->count())->toBe(2)
        ->and(Product::query()->sole()->tenant_id)->toBe($this->tenant->id);
});

it('reports a SKU repeated in the file on its later lines and keeps the first one', function () {
    $import = importProductCsv($this->owner,
        "CX-1,Primeira,un,\"1,00\",0,\n".
        "cx-1,Segunda,un,\"2,00\",0,\n"
    );

    expect($import)->total_rows->toBe(2)->created_count->toBe(1)->failed_count->toBe(1)
        ->and(Product::query()->sole()->name)->toBe('Primeira')
        ->and($import->errors()->sole())
        ->line->toBe(3)
        ->message->toBe('SKU repetido no arquivo (já aparece na linha 2).');
});

it('does not resurrect a product that is in the trash', function () {
    Product::factory()->for($this->tenant)->create(['sku' => 'CX-1', 'name' => 'Excluído'])->delete();

    $import = importProductCsv($this->owner, "CX-1,Novo,un,\"1,00\",0,\n");

    expect($import)->created_count->toBe(0)->failed_count->toBe(1)
        ->and($import->errors()->sole()->field)->toBe('sku')
        ->and(Product::onlyTrashed()->sole()->name)->toBe('Excluído')
        ->and(Product::query()->count())->toBe(0);
});

it('runs a chunk for the import company even without a logged-in user', function () {
    $import = ProductImport::query()->forceCreate([
        'tenant_id' => $this->tenant->id, 'user_id' => $this->owner->id, 'file_name' => 'x.csv',
        'status' => ProductImportStatus::Queued, 'total_rows' => 1,
    ]);
    auth()->logout();

    (new ImportProductRows($import->id, $this->tenant->id, [
        2 => ['sku' => 'CX-1', 'nome' => 'Caixa', 'unidade' => 'cx', 'preco' => '1,00', 'estoque_minimo' => '0', 'estoque_maximo' => ''],
    ]))->handle(app(CurrentTenant::class), app(ProductRowValidator::class));

    expect(Product::withoutTenancy()->sole()->tenant_id)->toBe($this->tenant->id)
        ->and(ProductImport::withoutTenancy()->find($import->id))
        ->status->toBe(ProductImportStatus::Processing)
        ->processed_rows->toBe(1)
        ->created_count->toBe(1)
        ->and(app(CurrentTenant::class)->check())->toBeFalse();
});

it('refuses a file with a wrong header before creating anything', function () {
    Bus::fake();
    $path = (string) tempnam(sys_get_temp_dir(), 'products-csv');
    file_put_contents($path, "codigo,descricao\nA,B\n");

    expect(fn () => app(StartProductImport::class)->handle($this->owner, $path, 'x.csv'))
        ->toThrow(InvalidProductCsv::class);

    expect(ProductImport::query()->count())->toBe(0);
    Bus::assertNothingBatched();
});

it('marks the import as failed when a chunk crashes after its retries', function () {
    $import = ProductImport::query()->forceCreate([
        'tenant_id' => $this->tenant->id, 'file_name' => 'x.csv', 'status' => ProductImportStatus::Processing, 'total_rows' => 1,
    ]);

    ProductImport::finish($import->id, hadFailures: true);
    ProductImport::finish($import->id, hadFailures: false);

    expect($import->refresh())->status->toBe(ProductImportStatus::Failed)->finished_at->not->toBeNull();
});
