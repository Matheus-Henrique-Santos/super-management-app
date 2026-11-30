<?php

namespace App\Enums;

enum ContactReason: string
{
    case Question = 'duvida';
    case Compliment = 'elogio';
    case Complaint = 'reclamacao';

    public function label(): string
    {
        return match ($this) {
            self::Question => 'Dúvida',
            self::Compliment => 'Elogio',
            self::Complaint => 'Reclamação',
        };
    }
}
