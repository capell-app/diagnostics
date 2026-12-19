<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Filament\Widgets;

use Capell\Diagnostics\Actions\DashboardReports\BuildQueueOperationsStatsAction;
use Capell\Diagnostics\Data\QueueOperationsStatsData;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;
use Override;

final class QueueOperationsStatsFilamentWidget extends StatsOverviewWidget
{
    protected ?string $pollingInterval = null;

    protected ?string $heading = null;

    protected int|array|null $columns = [
        'default' => 2,
        'lg' => 4,
    ];

    /**
     * @return array<int, Stat>
     */
    #[Override]
    protected function getStats(): array
    {
        $stats = BuildQueueOperationsStatsAction::run();

        return [
            Stat::make(__('capell-diagnostics::package.queue_operations_total_jobs'), Number::format($stats->totalJobs))
                ->chart($stats->dailyTotals)
                ->color('primary'),
            Stat::make(__('capell-diagnostics::package.queue_operations_succeeded_jobs'), Number::format($stats->succeededJobs))
                ->color('success'),
            Stat::make(__('capell-diagnostics::package.queue_operations_failed_jobs'), Number::format($stats->failedJobs))
                ->chart($stats->dailyFailures)
                ->color($stats->failedJobs > 0 ? 'danger' : 'gray'),
            Stat::make(
                __('capell-diagnostics::package.queue_operations_pending_jobs'),
                $stats->pendingJobs === null ? (string) __('capell-diagnostics::package.queue_operations_unknown') : Number::format($stats->pendingJobs),
            )
                ->description($this->pendingDescription($stats))
                ->color(in_array($stats->queueLivenessStatus, ['stale', 'unknown'], true) ? 'danger' : ($stats->runningJobs > 0 ? 'warning' : 'gray')),
        ];
    }

    private function pendingDescription(QueueOperationsStatsData $stats): string
    {
        $errors = [];

        foreach ($stats->pendingByQueue as $pendingStats) {
            if ($pendingStats->errorMessage !== null) {
                $errors[] = (string) __('capell-diagnostics::package.queue_operations_connection_error', [
                    'queue' => $pendingStats->queue,
                    'message' => $pendingStats->errorMessage,
                ]);
            }
        }

        if ($errors !== []) {
            return implode('; ', $errors);
        }

        return (string) __('capell-diagnostics::package.queue_operations_liveness', [
            'status' => __('capell-diagnostics::package.queue_liveness_' . $stats->queueLivenessStatus),
            'age' => $stats->oldestPendingJobAgeSeconds === null ? '-' : Number::format($stats->oldestPendingJobAgeSeconds),
            'seconds' => Number::format($stats->averageRuntimeSeconds),
        ]);
    }
}
