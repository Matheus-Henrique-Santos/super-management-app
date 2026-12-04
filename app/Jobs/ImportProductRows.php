<?php

namespace App\Jobs;

use App\Catalog\Import\ProductRow;
use App\Catalog\Import\ProductRowValidator;
use App\Enums\ProductImportStatus;
use App\Models\Product;
use App\Models\ProductImport;
use App\Models\Tenant;
use App\Tenancy\CurrentTenant;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Validates and upserts (by SKU, within the tenant) one chunk of an import.
 *
 * The whole chunk — products, error lines and counters — is written in a single
 * transaction, so a retry after a crash starts from a clean slate and never
 * counts a row twice. A bad line becomes an error record; it never fails the job.
 */
final class ImportProductRows implements ShouldQueue
{
    use Batchable, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [5, 30];

    /**
     * @param  array<int, array<string, string>>  $rows  rows keyed by their line in the file
     */
    public function __construct(
        public readonly int $importId,
        public readonly int $tenantId,
        public readonly array $rows,
    ) {}

    public function handle(CurrentTenant $currentTenant, ProductRowValidator $validator): void
    {
        if ($this->batch()?->cancelled() === true) {
            return;
        }

        // Queued jobs have no logged-in user: act explicitly as the import's company.
        $tenant = Tenant::query()->findOrFail($this->tenantId);

        $currentTenant->runAs($tenant, function () use ($validator): void {
            DB::transaction(function () use ($validator): void {
                $this->process($validator);
            });
        });
    }

    private function process(ProductRowValidator $validator): void
    {
        $import = ProductImport::query()->lockForUpdate()->findOrFail($this->importId);

        $valid = [];
        $errors = [];

        foreach ($this->rows as $line => $row) {
            $result = $validator->validate($row);

            if ($result instanceof ProductRow) {
                $valid[$line] = $result;

                continue;
            }

            foreach ($result as $field => $message) {
                $errors[] = ['line' => $line, 'field' => $field, 'message' => $message];
            }
        }

        // One query for the whole chunk; trashed products are included so they are not re-created.
        $existing = Product::withTrashed()
            ->whereIn('sku', array_map(fn (ProductRow $row): string => $row->sku, $valid))
            ->get()
            ->keyBy('sku');

        $created = 0;
        $updated = 0;

        foreach ($valid as $line => $row) {
            $product = $existing->get($row->sku);

            if ($product?->trashed()) {
                $errors[] = ['line' => $line, 'field' => 'sku', 'message' => 'Há um produto com este SKU na lixeira; restaure-o antes de importar.'];
                unset($valid[$line]);

                continue;
            }

            if ($product === null) {
                $product = new Product(['sku' => $row->sku]);
                $created++;
            } else {
                $updated++;
            }

            $product->fill($row->attributes())->save();
        }

        $now = now();

        $import->errors()->insert(array_map(fn (array $error): array => [
            ...$error,
            'product_import_id' => $import->id,
            'created_at' => $now,
        ], $errors));

        $import->forceFill([
            'status' => ProductImportStatus::Processing,
            'processed_rows' => $import->processed_rows + count($this->rows),
            'created_count' => $import->created_count + $created,
            'updated_count' => $import->updated_count + $updated,
            'failed_count' => $import->failed_count + (count($this->rows) - count($valid)),
        ])->save();
    }
}
