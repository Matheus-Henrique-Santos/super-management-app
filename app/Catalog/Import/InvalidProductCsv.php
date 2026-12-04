<?php

namespace App\Catalog\Import;

use RuntimeException;

/**
 * The file as a whole cannot be imported (unreadable, wrong header, no rows).
 * Problems in individual lines are not exceptions: they are reported per line.
 */
final class InvalidProductCsv extends RuntimeException
{
    public static function unreadable(): self
    {
        return new self('Não foi possível ler o arquivo.');
    }

    public static function empty(): self
    {
        return new self('O arquivo não tem nenhuma linha de produto abaixo do cabeçalho.');
    }

    public static function tooManyRows(int $max): self
    {
        return new self("O arquivo passa do limite de {$max} linhas; divida-o em arquivos menores.");
    }

    /**
     * @param  list<string>  $missing
     * @param  list<string>  $unknown
     */
    public static function header(array $missing, array $unknown): self
    {
        $problems = [];

        if ($missing !== []) {
            $problems[] = 'faltam as colunas '.implode(', ', $missing);
        }

        if ($unknown !== []) {
            $problems[] = 'colunas desconhecidas: '.implode(', ', $unknown);
        }

        return new self('Cabeçalho inválido: '.implode('; ', $problems).'. Esperado: '.implode(',', ProductCsvReader::COLUMNS).'.');
    }

    public static function duplicatedColumn(string $column): self
    {
        return new self("Cabeçalho inválido: a coluna {$column} aparece mais de uma vez.");
    }
}
