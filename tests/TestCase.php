<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // PostgreSQL has translate(text, from, to); App\Support\Unaccented needs it in SQLite too.
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::connection()->getPdo()->sqliteCreateFunction(
                'translate',
                fn (?string $text, string $from, string $to): ?string => $text === null
                    ? null
                    : strtr($text, array_combine(mb_str_split($from), mb_str_split($to))),
                3,
            );
        }
    }
}
