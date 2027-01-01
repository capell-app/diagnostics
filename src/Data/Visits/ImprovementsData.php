<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Data\Visits;

use Spatie\LaravelData\Data;

final class ImprovementsData extends Data
{
    /**
     * @param  list<ImprovementData>  $improvements  the most urgent first
     * @param  list<string>  $unknown  what Capell cannot see on this server
     */
    public function __construct(
        public readonly array $improvements,
        public readonly array $unknown,
    ) {}
}
