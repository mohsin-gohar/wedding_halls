<?php

namespace App\Support;

use Carbon\Carbon;
use DateTimeZone;

/**
 * Single source of truth for the public booking-calendar horizon.
 *
 * The calendar always opens on the current year and stays navigable for the
 * next five years. Computing the window at runtime prevents the application
 * from silently freezing in the past once a hard-coded year range expires.
 */
final class CalendarWindow
{
    public const HORIZON_YEARS = 5;

    public static function timezone(?string $configured): string
    {
        return $configured !== null && in_array($configured, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true)
            ? $configured
            : (string) config('app.timezone', 'UTC');
    }

    public static function startYear(?string $timezone = null): int
    {
        return (int) now($timezone)->year;
    }

    public static function endYear(?string $timezone = null): int
    {
        return self::startYear($timezone) + self::HORIZON_YEARS;
    }

    /**
     * @return array<int, int>
     */
    public static function years(?string $timezone = null): array
    {
        return range(self::startYear($timezone), self::endYear($timezone));
    }

    public static function clampYear(int $year, ?string $timezone = null): int
    {
        return max(self::startYear($timezone), min(self::endYear($timezone), $year));
    }

    public static function clampMonth(int $month): int
    {
        return max(1, min(12, $month));
    }

    public static function firstMonth(?string $timezone = null): Carbon
    {
        return Carbon::create(self::startYear($timezone), 1, 1, 0, 0, 0, $timezone)->startOfMonth();
    }

    /**
     * The earliest month a guest may actually navigate to. Past months in the
     * current year are intentionally excluded so the booking calendar can
     * never offer a date that has already elapsed.
     */
    public static function firstNavigableMonth(?string $timezone = null): Carbon
    {
        return now($timezone)->startOfMonth();
    }

    public static function lastMonth(?string $timezone = null): Carbon
    {
        return Carbon::create(self::endYear($timezone), 12, 1, 0, 0, 0, $timezone)->startOfMonth();
    }

    /**
     * Parse a strict Y-m-d value without allowing PHP's date overflow
     * (for example 2026-02-31 silently becoming 2026-03-03).
     */
    public static function parseDate(?string $value, ?string $timezone = null): ?Carbon
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = Carbon::createFromFormat('!Y-m-d', $value, $timezone);

        if (! $date || $date->format('Y-m-d') !== $value) {
            return null;
        }

        return $date->startOfDay();
    }

    public static function parseMonth(?string $value, ?string $timezone = null): ?Carbon
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $date = Carbon::createFromFormat('!Y-m', $value, $timezone);

        if (! $date || $date->format('Y-m') !== $value) {
            return null;
        }

        return $date->startOfMonth();
    }

    /**
     * Normalise a user-supplied month into the navigable booking window.
     */
    public static function normalizeMonth(?string $value, ?string $timezone = null): Carbon
    {
        $month = self::parseMonth($value, $timezone) ?? self::firstNavigableMonth($timezone);

        if ($month->lt(self::firstNavigableMonth($timezone))) {
            return self::firstNavigableMonth($timezone);
        }

        if ($month->gt(self::lastMonth($timezone))) {
            return self::lastMonth($timezone);
        }

        return $month;
    }

    public static function contains(Carbon $date, ?string $timezone = null): bool
    {
        return $date->toDateString() >= now($timezone)->toDateString()
            && $date->toDateString() <= self::lastMonth($timezone)->endOfMonth()->toDateString();
    }
}
