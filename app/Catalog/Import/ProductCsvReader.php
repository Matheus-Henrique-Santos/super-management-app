<?php

namespace App\Catalog\Import;

/**
 * Turns an uploaded CSV into rows keyed by column name, ready to be validated.
 *
 * Accepts what spreadsheets actually export in Brazil: comma or semicolon as the
 * delimiter (detected from the header), an optional UTF-8 BOM and Windows-1252
 * text (converted to UTF-8). Column order is free, names are case-insensitive,
 * and an unknown or missing column rejects the whole file before anything runs.
 */
final class ProductCsvReader
{
    /** @var list<string> */
    public const COLUMNS = ['sku', 'nome', 'unidade', 'preco', 'estoque_minimo', 'estoque_maximo'];

    public const MAX_ROWS = 10_000;

    /**
     * @return array<int, array<string, string>> rows keyed by their line in the file (header is line 1)
     */
    public function read(string $path): array
    {
        $contents = is_readable($path) ? file_get_contents($path) : false;

        if ($contents === false) {
            throw InvalidProductCsv::unreadable();
        }

        $stream = fopen('php://temp', 'r+');

        if ($stream === false) {
            throw InvalidProductCsv::unreadable();
        }

        $contents = self::toUtf8($contents);
        fwrite($stream, $contents);
        rewind($stream);

        try {
            return $this->rows($stream, self::detectDelimiter($contents));
        } finally {
            fclose($stream);
        }
    }

    /**
     * @param  resource  $stream
     * @return array<int, array<string, string>>
     */
    private function rows($stream, string $delimiter): array
    {
        $header = fgetcsv($stream, null, $delimiter, '"', '');

        if ($header === false || $header === [null]) {
            throw InvalidProductCsv::empty();
        }

        $columns = $this->columns($header);
        $rows = [];
        $line = 1;

        while (($record = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $line++;

            if ($record === [null] || implode('', array_map(fn ($value): string => trim((string) $value), $record)) === '') {
                continue;
            }

            if (count($rows) === self::MAX_ROWS) {
                throw InvalidProductCsv::tooManyRows(self::MAX_ROWS);
            }

            $row = [];

            foreach ($columns as $index => $column) {
                $row[$column] = trim((string) ($record[$index] ?? ''));
            }

            $rows[$line] = $row;
        }

        if ($rows === []) {
            throw InvalidProductCsv::empty();
        }

        return $rows;
    }

    /**
     * @param  array<int, string|null>  $header
     * @return array<int, string> column index => column name
     */
    private function columns(array $header): array
    {
        $columns = [];

        foreach ($header as $index => $name) {
            $name = mb_strtolower(trim((string) $name));

            if ($name === '') {
                continue;
            }

            if (in_array($name, $columns, true)) {
                throw InvalidProductCsv::duplicatedColumn($name);
            }

            $columns[$index] = $name;
        }

        $missing = array_values(array_diff(self::COLUMNS, $columns));
        $unknown = array_values(array_diff($columns, self::COLUMNS));

        if ($missing !== [] || $unknown !== []) {
            throw InvalidProductCsv::header($missing, $unknown);
        }

        return $columns;
    }

    private static function toUtf8(string $contents): string
    {
        if (str_starts_with($contents, "\xEF\xBB\xBF")) {
            $contents = substr($contents, 3);
        }

        if (! mb_check_encoding($contents, 'UTF-8')) {
            $contents = (string) mb_convert_encoding($contents, 'UTF-8', 'Windows-1252');
        }

        return $contents;
    }

    /**
     * Excel in pt-BR saves "CSV" with semicolons; everything else uses commas.
     */
    private static function detectDelimiter(string $contents): string
    {
        $firstLine = strtok($contents, "\r\n");

        if ($firstLine === false) {
            return ',';
        }

        return substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';
    }
}
