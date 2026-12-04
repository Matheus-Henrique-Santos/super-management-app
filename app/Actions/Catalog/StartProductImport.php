<?php

namespace App\Actions\Catalog;

use App\Catalog\Import\InvalidProductCsv;
use App\Catalog\Import\ProductCsvReader;
use App\Enums\ProductImportStatus;
use App\Jobs\ImportProductRows;
use App\Models\Product;
use App\Models\ProductImport;
use App\Models\User;
use Illuminate\Bus\Batch;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;

/**
 * Accepts a CSV of products and queues it as a batch of chunk jobs.
 *
 * The file is read and its header checked right away, so a wrong file is refused
 * on the spot instead of producing a failed import. A SKU repeated inside the file
 * is reported on its later lines (the first occurrence wins), which also keeps two
 * chunks from ever writing the same product.
 */
final class StartProductImport
{
    public const CHUNK_SIZE = 100;

    public function __construct(private readonly ProductCsvReader $reader) {}

    /**
     * @throws InvalidProductCsv
     */
    public function handle(User $user, string $path, string $fileName): ProductImport
    {
        $rows = $this->reader->read($path);

        $firstLineBySku = [];
        $duplicates = [];

        foreach ($rows as $line => $row) {
            $sku = Product::normalizeSku($row['sku'] ?? '');

            if ($sku === '') {
                continue;
            }

            if (isset($firstLineBySku[$sku])) {
                $duplicates[] = [
                    'line' => $line,
                    'field' => 'sku',
                    'message' => "SKU repetido no arquivo (já aparece na linha {$firstLineBySku[$sku]}).",
                ];
                unset($rows[$line]);

                continue;
            }

            $firstLineBySku[$sku] = $line;
        }

        $import = DB::transaction(function () use ($user, $fileName, $rows, $duplicates): ProductImport {
            $import = new ProductImport;
            $import->forceFill([
                // Explicit, so the action also works where no user is logged in (console, tests).
                'tenant_id' => $user->tenant_id,
                'user_id' => $user->id,
                'file_name' => mb_substr($fileName, 0, 255),
                'status' => $rows === [] ? ProductImportStatus::Completed : ProductImportStatus::Queued,
                'total_rows' => count($rows) + count($duplicates),
                'processed_rows' => count($duplicates),
                'failed_count' => count($duplicates),
                'finished_at' => $rows === [] ? now() : null,
            ])->save();

            $now = now();
            $import->errors()->insert(array_map(
                fn (array $error): array => [...$error, 'product_import_id' => $import->id, 'created_at' => $now],
                $duplicates,
            ));

            return $import;
        });

        if ($rows === []) {
            return $import;
        }

        $importId = $import->id;

        $jobs = array_map(
            fn (array $chunk): ImportProductRows => new ImportProductRows($importId, $import->tenant_id, $chunk),
            array_chunk($rows, self::CHUNK_SIZE, preserve_keys: true),
        );

        $batch = Bus::batch($jobs)
            ->name("product-import:{$importId}")
            ->allowFailures()
            ->finally(function (Batch $batch) use ($importId): void {
                ProductImport::finish($importId, $batch->failedJobs > 0);
            })
            ->dispatch();

        $import->forceFill(['batch_id' => $batch->id])->saveQuietly();

        return $import;
    }
}
