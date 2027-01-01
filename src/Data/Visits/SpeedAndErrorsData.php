<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Data\Visits;

use Spatie\LaravelData\Data;

final class SpeedAndErrorsData extends Data
{
    /**
     * @param  list<VisitedPageData>  $slow
     * @param  list<VisitedPageData>  $failed
     * @param  list<VisitedPageData>  $missing
     */
    public function __construct(
        public readonly array $slow,
        public readonly array $failed,
        public readonly array $missing,
    ) {}
}
