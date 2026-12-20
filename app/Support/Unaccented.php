<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Expression;
use Illuminate\Database\Grammar;

/**
 * A text column read without accents, for searches: "cafe" finds "Café" and the other
 * way round, as long as the typed term goes through term() too.
 *
 *     $query->whereLike(new Unaccented('products.name'), '%'.Unaccented::term($typed).'%')
 *
 * PostgreSQL's built-in translate() instead of its unaccent extension, which a managed
 * database may not let the application create. SQLite has neither: tests/TestCase.php
 * provides the function for the local test run.
 */
final readonly class Unaccented implements Expression
{
    /** Accented letters used in Portuguese and in common foreign names, by plain letter. */
    private const LETTERS = [
        'a' => 'áàâãäå', 'e' => 'éèêë', 'i' => 'íìîï', 'o' => 'óòôõö', 'u' => 'úùûü', 'c' => 'ç', 'n' => 'ñ',
        'A' => 'ÁÀÂÃÄÅ', 'E' => 'ÉÈÊË', 'I' => 'ÍÌÎÏ', 'O' => 'ÓÒÔÕÖ', 'U' => 'ÚÙÛÜ', 'C' => 'Ç', 'N' => 'Ñ',
    ];

    /**
     * @param  string  $column  A column name from the code, never from user input
     */
    public function __construct(private string $column) {}

    public static function term(string $term): string
    {
        return strtr($term, self::map());
    }

    public function getValue(Grammar $grammar): string
    {
        $map = self::map();

        return sprintf(
            "translate(%s, '%s', '%s')",
            $grammar->wrap($this->column),
            implode('', array_keys($map)),
            implode('', $map),
        );
    }

    /**
     * @return array<string, string> accented letter => plain letter
     */
    private static function map(): array
    {
        $map = [];

        foreach (self::LETTERS as $plain => $accented) {
            foreach (mb_str_split($accented) as $letter) {
                $map[$letter] = $plain;
            }
        }

        return $map;
    }
}
