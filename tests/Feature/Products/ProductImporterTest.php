<?php

use App\Enums\ProductImportStatus;
use App\Livewire\Products\ProductImporter;
use App\Models\Product;
use App\Models\ProductImport;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;

beforeEach(function () {
    $this->tenant = Tenant::factory()->create();
    $this->owner = User::factory()->for($this->tenant)->owner()->create();
});

function productUpload(string $body, string $name = 'produtos.csv'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "sku,nome,unidade,preco,estoque_minimo,estoque_maximo\n".$body);
}

it('lets owners and managers open the import page and forbids operators', function (string $role, int $status) {
    $user = User::factory()->for($this->tenant)->{$role}()->create();

    $this->actingAs($user)->get(route('products.import'))->assertStatus($status);
})->with([
    'owner' => ['owner', 200],
    'manager' => ['manager', 200],
    'operator' => ['operator', 403],
]);

it('forbids an operator from mounting the component', function () {
    $operator = User::factory()->for($this->tenant)->operator()->create();

    Livewire::actingAs($operator)->test(ProductImporter::class)->assertForbidden();
});

it('imports an uploaded file and shows the result with its error report', function () {
    Livewire::actingAs($this->owner)->test(ProductImporter::class)
        ->set('file', productUpload("CX-1,Caixa,cx,\"12,50\",5,20\nLT-2,Lata,pacote,\"1,00\",0,\n"))
        ->call('import')
        ->assertHasNoErrors()
        ->assertSet('file', null)
        ->assertSee('produtos.csv')
        ->assertSee(ProductImportStatus::Completed->label())
        ->assertSee('Erros de produtos.csv')
        ->assertSee('Unidade inválida');

    expect(Product::query()->sole()->sku)->toBe('CX-1')
        ->and(ProductImport::query()->sole())
        ->user_id->toBe($this->owner->id)
        ->created_count->toBe(1)
        ->failed_count->toBe(1);
});

it('refuses a file with a wrong header without creating an import', function () {
    Livewire::actingAs($this->owner)->test(ProductImporter::class)
        ->set('file', UploadedFile::fake()->createWithContent('x.csv', "codigo;descricao\nA;B\n"))
        ->call('import')
        ->assertHasErrors('file');

    expect(ProductImport::query()->count())->toBe(0);
});

it('requires a file of at most 2 MB', function () {
    Livewire::actingAs($this->owner)->test(ProductImporter::class)
        ->call('import')
        ->assertHasErrors(['file' => 'required'])
        ->set('file', UploadedFile::fake()->create('grande.csv', 2049, 'text/csv'))
        ->call('import')
        ->assertHasErrors(['file' => 'max']);
});

it('polls only while an import is running', function () {
    $component = Livewire::actingAs($this->owner)->test(ProductImporter::class)->assertDontSeeHtml('wire:poll');

    ProductImport::query()->forceCreate([
        'tenant_id' => $this->tenant->id, 'file_name' => 'lento.csv', 'status' => ProductImportStatus::Processing,
        'total_rows' => 200, 'processed_rows' => 50,
    ]);

    $component->call('$refresh')->assertSeeHtml('wire:poll.2s')->assertSee('50/200');
});

it('lists only imports of the current company and 404s on another one', function () {
    $other = Tenant::factory()->create();
    $theirs = ProductImport::withoutTenancy()->forceCreate([
        'tenant_id' => $other->id, 'file_name' => 'deles.csv', 'status' => ProductImportStatus::Completed,
        'total_rows' => 1, 'failed_count' => 1,
    ]);

    Livewire::actingAs($this->owner)->test(ProductImporter::class)
        ->assertDontSee('deles.csv')
        ->call('showErrors', $theirs->id)
        ->assertNotFound();
});
