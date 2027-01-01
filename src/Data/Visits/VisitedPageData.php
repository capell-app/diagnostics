<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Data\Visits;

use Spatie\LaravelData\Data;

/** One address on "Speed and errors". */
final class VisitedPageData extends Data
{
    public function __construct(
        public readonly int $siteId,
        public readonly string $address,
        /** Slow visits, failed visits or visits to a missing address, whatever the list is about. */
        public readonly int $times,
        public readonly string $lastDay,
        /** Half of its visitors wait this long or less. Null with too few visits. */
        public readonly ?int $usualMilliseconds = null,
        public readonly ?int $longestMilliseconds = null,
        /** False when `times` was worked out from a sample. */
        public readonly bool $isExact = true,
    ) {}

    public function path(): string
    {
        $path = parse_url($this->address, PHP_URL_PATH);

        return is_string($path) ? rawurldecode($path) : '/';
    }
}
