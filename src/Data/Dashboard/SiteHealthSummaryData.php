<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Data\Dashboard;

use Capell\Diagnostics\Enums\SiteHealthHeadline;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\DataCollection;

/**
 * The dashboard site-health summary: a scoped headline plus every outcome
 * that fed into it, already split and ranked so the presentation layer never
 * has to re-derive ordering or re-run a check.
 */
final class SiteHealthSummaryData extends Data
{
    /**
     * @param  DataCollection<int, SiteHealthOutcomeData>  $issues  Non-healthy outcomes, ranked failing/warning/unknown/unavailable.
     * @param  DataCollection<int, SiteHealthOutcomeData>  $healthy  Passing outcomes, meant to render collapsed.
     */
    public function __construct(
        public readonly SiteHealthHeadline $headline,
        public readonly DataCollection $issues,
        public readonly DataCollection $healthy,
        public readonly ?string $systemHealthUrl = null,
    ) {}
}
