<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Support\Visits;

/** The switch and the limits in `capell-diagnostics.page_visits`. */
final class VisitSettings
{
    public static function enabled(): bool
    {
        return filter_var(config('capell-diagnostics.page_visits.enabled', true), FILTER_VALIDATE_BOOL);
    }

    /** One visit in this many is kept. */
    public static function sampleRate(): int
    {
        return self::number('sample_rate', 10);
    }

    /** A visit that took at least this long is always kept and counts as slow. */
    public static function slowMilliseconds(): int
    {
        return self::number('slow_milliseconds', 2000);
    }

    /** The most rows written in one minute, half for the sample and half for slow visits and errors. */
    public static function perMinute(): int
    {
        return max(2, self::number('per_minute', 120));
    }

    /** The most rows written in one day, halved the same way. It keeps a month of visits quick to read. */
    public static function perDay(): int
    {
        return max(2, self::number('per_day', 5000));
    }

    public static function retentionDays(): int
    {
        return self::number('retention_days', 30);
    }

    private static function number(string $key, int $default): int
    {
        $configured = config('capell-diagnostics.page_visits.' . $key);

        return is_numeric($configured) && $configured >= 1 ? (int) $configured : $default;
    }
}
