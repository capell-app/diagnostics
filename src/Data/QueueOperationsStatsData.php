<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Data;

use Spatie\LaravelData\Data;

final class QueueOperationsStatsData extends Data
{
    /**
     * @param  int|null  $pendingJobs  Null when the queue driver could not report pending counts
     *                                 for at least one queue — treat as unknown, never as zero.
     * @param  array<int, int>  $dailyTotals
     * @param  array<int, int>  $dailyFailures
     * @param  list<QueuePendingStatsData>  $pendingByQueue
     */
    public function __construct(
        public readonly int $totalJobs,
        public readonly int $succeededJobs,
        public readonly int $failedJobs,
        public readonly int $runningJobs,
        public readonly ?int $pendingJobs,
        public readonly ?int $oldestPendingJobAgeSeconds,
        public readonly array $pendingByQueue,
        public readonly string $queueLivenessStatus,
        public readonly int $averageRuntimeSeconds,
        public readonly array $dailyTotals,
        public readonly array $dailyFailures,
    ) {}
}
