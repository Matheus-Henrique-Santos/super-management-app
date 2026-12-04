<?php

namespace App\Livewire\Products;

use App\Actions\Catalog\StartProductImport;
use App\Catalog\Import\InvalidProductCsv;
use App\Catalog\Import\ProductCsvReader;
use App\Models\Product;
use App\Models\ProductImport;
use App\Models\ProductImportError;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Upload a CSV of products, follow its progress (polling only while something is
 * running) and read the per-line error report. Owners and managers only.
 */
class ProductImporter extends Component
{
    use WithFileUploads;

    public const MAX_KILOBYTES = 2048;

    public const RECENT = 10;

    public const MAX_ERRORS_SHOWN = 200;

    /** @var TemporaryUploadedFile|null */
    public $file = null;

    public ?int $selectedImportId = null;

    public function mount(): void
    {
        Gate::authorize('import', Product::class);
    }

    public function import(StartProductImport $start): void
    {
        Gate::authorize('import', Product::class);

        $this->validate(
            ['file' => ['required', 'file', 'mimes:csv,txt', 'max:'.self::MAX_KILOBYTES]],
            [
                'file.required' => 'Escolha um arquivo CSV.',
                'file.mimes' => 'O arquivo deve ser um CSV.',
                'file.max' => 'O arquivo deve ter no máximo 2 MB.',
            ],
        );

        /** @var User $user */
        $user = auth()->user();
        $file = $this->file;

        if (! $file instanceof TemporaryUploadedFile) {
            $this->addError('file', 'Escolha um arquivo CSV.');

            return;
        }

        try {
            $import = $start->handle($user, (string) $file->getRealPath(), $file->getClientOriginalName());
        } catch (InvalidProductCsv $exception) {
            $this->addError('file', $exception->getMessage());

            return;
        }

        $file->delete();
        $this->reset('file');
        $this->selectedImportId = $import->id;
    }

    public function showErrors(int $importId): void
    {
        // Scoped query: an import of another company is simply not found.
        $this->selectedImportId = ProductImport::query()->findOrFail($importId)->id;
    }

    public function render(): View
    {
        $imports = ProductImport::query()->with('user')->latest('id')->limit(self::RECENT)->get();
        $selected = $this->selectedImportId === null ? null : ProductImport::query()->find($this->selectedImportId);

        return view('livewire.products.product-importer', [
            'imports' => $imports,
            'running' => $imports->contains(fn (ProductImport $import): bool => $import->status->isRunning()),
            'selected' => $selected,
            'importErrors' => $this->errorsOf($selected),
            'columns' => implode(',', ProductCsvReader::COLUMNS),
        ]);
    }

    /**
     * @return Collection<int, ProductImportError>
     */
    private function errorsOf(?ProductImport $import): Collection
    {
        if ($import === null) {
            return new Collection;
        }

        return $import->errors()->orderBy('line')->orderBy('id')->limit(self::MAX_ERRORS_SHOWN)->get();
    }
}
