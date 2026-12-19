<?php

use App\Livewire\Products\ProductEditor;
use App\Livewire\Suppliers\SupplierEditor;
use App\Livewire\Warehouses\WarehouseEditor;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    app()->setLocale('pt_BR');
    $this->owner = User::factory()->for(Tenant::factory()->create())->owner()->create();
});

it('shows the errors of the registration forms in Portuguese', function (string $editor, array $messages) {
    $html = html_entity_decode(Livewire::actingAs($this->owner)->test($editor)->call('save')->html());

    foreach ($messages as $message) {
        expect($html)->toContain($message);
    }
    expect($html)->not->toContain('field is required');
})->with([
    'product' => [ProductEditor::class, ['Informe o campo SKU.', 'Informe o campo nome.', 'Informe o campo preço de venda.']],
    'supplier' => [SupplierEditor::class, ['Informe o campo razão social.', 'Informe o campo CNPJ.']],
    'warehouse' => [WarehouseEditor::class, ['Informe o campo código.', 'Informe o campo nome.']],
]);

it('summarizes the errors of an API answer in Portuguese', function () {
    $validator = Validator::make([], ['nome' => 'required', 'preço' => 'required', 'unidade' => 'required']);

    expect((new ValidationException($validator))->getMessage())->toBe('Informe o campo nome. (e mais 2 erros)');
});

it('has a Portuguese message for every validation rule used in the app', function () {
    $code = collect(File::allFiles(app_path()))->map(fn ($file) => $file->getContents())->implode("\n");

    $missing = collect(Lang::get('validation', [], 'en'))->keys()
        ->filter(fn (string $rule) => preg_match("/'".preg_quote($rule, '/')."(:[^']*)?'|Rule::".str($rule)->camel()."\(/", $code) === 1)
        ->reject(fn (string $rule) => Lang::hasForLocale("validation.{$rule}", 'pt_BR'))
        ->values()->all();

    expect($missing)->toBe([]);
});
