<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Data\Visits;

use Spatie\LaravelData\Data;

/** What Capell can see of its server. Null stands for "not known", never for "all is well". */
final class ServerFactsData extends Data
{
    public function __construct(
        public readonly ?bool $opcache = null,
        public readonly ?float $freeDiskBytes = null,
        public readonly ?float $totalDiskBytes = null,
        public readonly ?bool $queueWorkerStopped = null,
        public readonly int $waitingJobs = 0,
        /** The stored pages of a domain were not all made again after an update. */
        public readonly bool $rebuildStopped = false,
    ) {}
}
