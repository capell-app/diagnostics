<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Support\Visits;

use Capell\Diagnostics\Data\Visits\SpeedData;
use Illuminate\Support\Number;

/** Says the figures in words. */
final class SpeedText
{
    public static function seconds(int $milliseconds): string
    {
        $seconds = $milliseconds / 1000;

        return (string) Number::format($seconds, maxPrecision: $seconds < 0.095 ? 2 : 1, locale: app()->getLocale());
    }

    /** The same with its unit, "1 second" or "0.4 seconds". */
    public static function duration(int $milliseconds): string
    {
        return trans_choice('capell-diagnostics::speed.seconds', round($milliseconds / 1000, 1) === 1.0 ? 1 : 2, ['seconds' => self::seconds($milliseconds)]);
    }

    public static function headline(SpeedData $speed): string
    {
        return $speed->milliseconds === null
            ? __('capell-diagnostics::speed.too_few')
            : __('capell-diagnostics::speed.most_wait', ['time' => self::duration($speed->milliseconds)]);
    }

    /** What the pages did, or how the recording works while there is nothing to say yet. */
    public static function detail(SpeedData $speed, int $days): string
    {
        if ($speed->milliseconds === null && $speed->slowPages === 0) {
            return __('capell-diagnostics::speed.too_few_detail', ['rate' => VisitSettings::sampleRate()]);
        }

        return trans_choice('capell-diagnostics::speed.slow_pages_' . ($days === 7 ? 'week' : 'month'), $speed->slowPages);
    }
}
