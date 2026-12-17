<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * The days the academy counts in: `app.business_timezone` (Madrid). A day the
 * admin types (a coupon's last day, a piece of news's date) is that day there,
 * and an instant is shown as the day it falls on there. Instants are stored in
 * UTC, so a day read as UTC midnight began and ended an hour or two early.
 */
final class BusinessCalendar
{
    public static function timezone(): string
    {
        return (string) config('app.business_timezone');
    }

    /** The first second of a day (YYYY-MM-DD) of the calendar, in UTC. */
    public static function startOfDay(string $day): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $day, self::timezone())->utc();
    }

    /**
     * The last second of a day (YYYY-MM-DD) of the calendar, in UTC: whole
     * seconds, as the database keeps them (a fraction would round to the next day).
     */
    public static function endOfDay(string $day): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $day, self::timezone())->setTime(23, 59, 59)->utc();
    }

    /**
     * The first second of the calendar's current month, in UTC: the instants
     * the database stores are compared with it as they are, so a sale at
     * 00:30 on the 1st in Madrid (22:30 UTC the day before) is that month's.
     */
    public static function startOfMonth(): CarbonImmutable
    {
        return CarbonImmutable::now(self::timezone())->startOfMonth()->utc();
    }

    /** The day (YYYY-MM-DD) of the calendar an instant falls on. */
    public static function dayOf(?CarbonInterface $instant): ?string
    {
        return $instant === null ? null : CarbonImmutable::instance($instant)->setTimezone(self::timezone())->toDateString();
    }

    /** An instant as its day of the calendar, written out in a language («17 de diciembre de 2026»). */
    public static function longDate(?CarbonInterface $instant, string $locale): ?string
    {
        return $instant === null ? null : CarbonImmutable::instance($instant)->setTimezone(self::timezone())->locale($locale)->isoFormat('LL');
    }
}
