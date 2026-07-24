<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Data;

use Spatie\LaravelData\Data;

final class QueuePendingStatsData extends Data
{
    public function __construct(
        public readonly string $queue,
        public readonly int $pendingJobs,
        public readonly ?int $oldestPendingJobAgeSeconds,
    ) {}
}
