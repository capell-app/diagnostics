<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Data\Visits;

use Spatie\LaravelData\Data;

/** How long visitors wait. Every figure is null while there are too few visits to say it. */
final class SpeedData extends Data
{
    /**
     * @param  int|null  $milliseconds  three of four visitors wait this long or less
     * @param  int  $slowPages  pages that were slow more than once
     * @param  array<string, int|null>  $days  the same time for each day, oldest first
     */
    public function __construct(
        public readonly ?int $milliseconds,
        public readonly int $slowPages,
        public readonly array $days,
        public readonly int $recorded,
    ) {}
}
