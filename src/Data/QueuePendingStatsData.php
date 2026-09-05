<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Data;

use Spatie\LaravelData\Data;

final class QueuePendingStatsData extends Data
{
    /**
     * @param  int|null  $pendingJobs  Null when the queue driver could not report a size (a real
     *                                 error, not an empty queue) — never coerce this to 0.
     */
    public function __construct(
        public readonly string $queue,
        public readonly ?int $pendingJobs,
        public readonly ?int $oldestPendingJobAgeSeconds,
    ) {}
}
