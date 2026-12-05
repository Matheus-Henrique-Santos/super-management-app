<?php

namespace App\Enums;

/**
 * What happened to an audited record.
 */
enum AuditAction: string
{
    case Created = 'created';
    case Updated = 'updated';
    case Deleted = 'deleted';
    case Restored = 'restored';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Criou',
            self::Updated => 'Alterou',
            self::Deleted => 'Excluiu',
            self::Restored => 'Restaurou',
        };
    }
}
