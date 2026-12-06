<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * The company's wall clock. Moments are stored in UTC; every date and time shown
 * to a person goes through here, so the same instant reads the same on every screen.
 *
 * Calendar dates without a time (a delivery forecast, a token's expiry day picked
 * in a form) are not moments and are formatted as they are, never shifted.
 */
final class LocalTime
{
    public const TIMEZONE = 'America/Sao_Paulo';

    /** "05/12/2026 14:30" in the company's time zone, or $empty when there is no moment. */
    public static function dateTime(CarbonInterface|string|null $moment, string $empty = '—'): string
    {
        return self::format($moment, 'd/m/Y H:i', $empty);
    }

    /** "05/12 14:30", for compact lists where the year is obvious. */
    public static function shortDateTime(CarbonInterface|string|null $moment, string $empty = '—'): string
    {
        return self::format($moment, 'd/m H:i', $empty);
    }

    /** The local calendar day of a moment: "05/12/2026". */
    public static function date(CarbonInterface|string|null $moment, string $empty = '—'): string
    {
        return self::format($moment, 'd/m/Y', $empty);
    }

    /** A calendar date (no time, no zone) as "05/12/2026". */
    public static function calendarDate(CarbonInterface|string|null $date, string $empty = '—'): string
    {
        if ($date === null || $date === '') {
            return $empty;
        }

        $date = $date instanceof CarbonInterface ? $date : CarbonImmutable::parse(substr($date, 0, 10), 'UTC');

        return $date->format('d/m/Y');
    }

    /** Today in the company's time zone, at midnight. */
    public static function today(): Carbon
    {
        return Carbon::today(self::TIMEZONE);
    }

    private static function format(CarbonInterface|string|null $moment, string $pattern, string $empty): string
    {
        if ($moment === null || $moment === '') {
            return $empty;
        }

        // Raw values (as stored in the activity log) are UTC timestamps without a zone.
        $moment = $moment instanceof CarbonInterface ? $moment->toImmutable() : CarbonImmutable::parse($moment, 'UTC');

        return $moment->setTimezone(self::TIMEZONE)->format($pattern);
    }
}
