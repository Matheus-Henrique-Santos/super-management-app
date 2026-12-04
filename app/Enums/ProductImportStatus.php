<?php

namespace App\Enums;

/**
 * Lifecycle of a CSV product import: queued when the file is accepted, processing
 * once the first chunk runs, then completed (rows may still have failed validation)
 * or failed (a chunk crashed after its retries, so some rows were not processed).
 */
enum ProductImportStatus: string
{
    case Queued = 'queued';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Na fila',
            self::Processing => 'Processando',
            self::Completed => 'Concluída',
            self::Failed => 'Falhou',
        };
    }

    public function isRunning(): bool
    {
        return $this === self::Queued || $this === self::Processing;
    }
}
