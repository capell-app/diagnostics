<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Support\Visits;

use Illuminate\Support\Facades\Cache;

/**
 * Keeps a flood from filling the database. The first visits of a minute are all kept, then every second one, every
 * fourth one and so on, up to a fixed number. A kept visit counts for the ones left out before it, so the figures
 * stay right on a busy site.
 */
final class VisitLimit
{
    /** How many times the share is halved before the fixed number of a minute is reached. */
    private const int STEPS = 8;

    /** More for a day, so that even a flood from the morning leaves room for the evening. */
    private const int STEPS_A_DAY = 12;

    /**
     * More minutes or days than an entry lives, so a key is always empty when its turn comes again. The file and
     * database caches remove an entry only when its own key is asked for again, so a new key each time would leave
     * one behind for ever.
     */
    private const int KEYS = 10;

    /** The number of visits this one stands for among its kind, or null when it is not kept. */
    public static function admit(bool $alwaysKept): ?int
    {
        $ofMinute = self::share('minute', 60, $alwaysKept, VisitSettings::perMinute(), self::STEPS);
        $ofDay = $ofMinute === null ? null : self::share('day', 86400, $alwaysKept, VisitSettings::perDay(), self::STEPS_A_DAY);

        return $ofDay === null ? null : $ofMinute * $ofDay;
    }

    public static function shareOf(int $number, int $limit, int $steps = self::STEPS): ?int
    {
        $perStep = max(1, intdiv($limit, $steps));
        $share = 1;
        $before = 0;

        for ($kept = 0; $kept + $perStep <= $limit; $kept += $perStep) {
            $position = $number - $before;

            if ($position <= $perStep * $share) {
                return $position % $share === 0 ? $share : null;
            }

            $before += $perStep * $share;
            $share *= 2;
        }

        return null;
    }

    private static function share(string $period, int $seconds, bool $alwaysKept, int $limit, int $steps): ?int
    {
        $turn = intdiv(now()->getTimestamp(), $seconds) % self::KEYS;
        $key = implode(':', ['capell-diagnostics.page-visits', $alwaysKept ? 'kept' : 'sample', $period, $turn]);
        Cache::add($key, 0, 2 * $seconds);
        $number = Cache::increment($key);

        // Without a counter there is no limit either, so nothing is written.
        return is_numeric($number) ? self::shareOf((int) $number, intdiv($limit, 2), $steps) : null;
    }
}
