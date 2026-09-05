<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\DashboardReports;

use Capell\Core\Data\Database\SqlFragment;
use Capell\Core\Facades\CapellDatabase;
use Capell\Diagnostics\Data\QueueOperationsStatsData;
use Capell\Diagnostics\Data\QueuePendingStatsData;
use Capell\Diagnostics\Models\PendingQueueJob;
use Capell\Diagnostics\Models\QueueMonitor;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Lorisleiva\Actions\Action;
use Throwable;

/**
 * @method static QueueOperationsStatsData run(?int $days = null)
 */
final class BuildQueueOperationsStatsAction extends Action
{
    public function handle(?int $days = null): QueueOperationsStatsData
    {
        $configuredTrendDays = config('capell-diagnostics.queue_monitor.trend_days', 7);
        $days = max(1, $days ?? (is_numeric($configuredTrendDays) ? (int) $configuredTrendDays : 7));
        $model = new QueueMonitor;
        $pendingStats = $this->pendingJobStats();

        if (! Schema::connection($model->getConnectionName())->hasTable($model->getTable())) {
            return new QueueOperationsStatsData(
                0,
                0,
                0,
                0,
                $pendingStats['count'],
                $pendingStats['oldest_age_seconds'],
                $pendingStats['by_queue'],
                $this->queueLivenessStatus(0, $pendingStats['count'], $pendingStats['oldest_age_seconds']),
                0,
                array_fill(0, $days, 0),
                array_fill(0, $days, 0),
            );
        }

        $averageRuntime = $this->averageRuntimeExpression($model);
        $summaryQuery = QueueMonitor::query()
            ->selectRaw('COUNT(*) as total_jobs')
            ->selectRaw('SUM(CASE WHEN finished_at IS NOT NULL AND failed = ? THEN 1 ELSE 0 END) as succeeded_jobs', [false])
            ->selectRaw('SUM(CASE WHEN finished_at IS NOT NULL AND failed = ? THEN 1 ELSE 0 END) as failed_jobs', [true])
            ->selectRaw('SUM(CASE WHEN finished_at IS NULL THEN 1 ELSE 0 END) as running_jobs');
        new SqlFragment(
            $averageRuntime->sql . ' as average_runtime_seconds',
            $averageRuntime->bindings,
        )->applySelect($summaryQuery->getQuery());
        $summary = $summaryQuery->first();

        $runningJobs = (int) ($summary?->getAttribute('running_jobs') ?? 0);

        return new QueueOperationsStatsData(
            totalJobs: (int) ($summary?->getAttribute('total_jobs') ?? 0),
            succeededJobs: (int) ($summary?->getAttribute('succeeded_jobs') ?? 0),
            failedJobs: (int) ($summary?->getAttribute('failed_jobs') ?? 0),
            runningJobs: $runningJobs,
            pendingJobs: $pendingStats['count'],
            oldestPendingJobAgeSeconds: $pendingStats['oldest_age_seconds'],
            pendingByQueue: $pendingStats['by_queue'],
            queueLivenessStatus: $this->queueLivenessStatus($runningJobs, $pendingStats['count'], $pendingStats['oldest_age_seconds']),
            averageRuntimeSeconds: (int) ceil((float) ($summary?->getAttribute('average_runtime_seconds') ?? 0)),
            dailyTotals: $this->dailyTrend($days, 'total'),
            dailyFailures: $this->dailyTrend($days, 'failed'),
        );
    }

    private function averageRuntimeExpression(QueueMonitor $model): SqlFragment
    {
        $grammar = $model->getConnection()->getQueryGrammar();
        $elapsed = CapellDatabase::for($model)
            ->queryDialect()
            ->elapsedSeconds(
                SqlFragment::raw($grammar->wrap('started_at')),
                SqlFragment::raw($grammar->wrap('finished_at')),
            );

        return new SqlFragment('AVG(' . $elapsed->sql . ')', $elapsed->bindings);
    }

    /**
     * @return array<int, int>
     */
    private function dailyTrend(int $days, string $mode): array
    {
        $start = now()->subDays($days - 1)->startOfDay();
        $dateExpression = 'DATE(created_at)';
        $valueExpression = $mode === 'failed'
            ? 'SUM(CASE WHEN finished_at IS NOT NULL AND failed = ? THEN 1 ELSE 0 END)'
            : 'COUNT(*)';
        $valueBindings = $mode === 'failed' ? [true] : [];

        $rows = QueueMonitor::query()
            ->where('created_at', '>=', $start)
            ->selectRaw($dateExpression . ' as monitor_date')
            ->selectRaw($valueExpression . ' as monitor_count', $valueBindings)
            ->groupByRaw($dateExpression)
            ->pluck('monitor_count', 'monitor_date');

        $trend = [];

        for ($dayOffset = $days - 1; $dayOffset >= 0; $dayOffset--) {
            $date = now()->subDays($dayOffset)->toDateString();
            $trend[] = (int) ($rows[$date] ?? 0);
        }

        return $trend;
    }

    /**
     * @return array{count: int|null, oldest_age_seconds: int|null, by_queue: list<QueuePendingStatsData>}
     */
    private function pendingJobStats(): array
    {
        $pendingModel = new PendingQueueJob;
        $connection = $pendingModel->getConnectionName();
        $table = $pendingModel->getTable();
        $queues = DiscoverQueueMonitorQueuesAction::run();

        if (Schema::connection($connection)->hasTable($table)) {
            $pendingByQueue = array_map(function (string $queue): QueuePendingStatsData {
                $query = PendingQueueJob::query()
                    ->where('queue', $queue)
                    ->where('available_at', '<=', now()->getTimestamp());

                return new QueuePendingStatsData(
                    queue: $queue,
                    pendingJobs: (int) (clone $query)->count(),
                    oldestPendingJobAgeSeconds: $this->ageInSeconds((clone $query)->min('created_at')),
                );
            }, $queues);

            return [
                'count' => array_sum(array_map(static fn (QueuePendingStatsData $stats): ?int => $stats->pendingJobs, $pendingByQueue)),
                'oldest_age_seconds' => $this->oldestPendingAge($pendingByQueue),
                'by_queue' => $pendingByQueue,
            ];
        }

        $pendingByQueue = array_map(
            fn (string $queue): QueuePendingStatsData => new QueuePendingStatsData($queue, $this->pendingJobsFromQueueSize([$queue]), null),
            $queues,
        );

        $pendingCounts = array_map(static fn (QueuePendingStatsData $stats): ?int => $stats->pendingJobs, $pendingByQueue);

        return [
            'count' => in_array(null, $pendingCounts, true) ? null : array_sum($pendingCounts),
            'oldest_age_seconds' => null,
            'by_queue' => $pendingByQueue,
        ];
    }

    /**
     * @param  list<string>  $queues
     * @return int|null Null when the queue driver could not report a size (a real error, not an empty queue).
     */
    private function pendingJobsFromQueueSize(array $queues): ?int
    {
        $total = 0;

        foreach ($queues as $queue) {
            try {
                $total += Queue::size($queue);
            } catch (Throwable) {
                return null;
            }
        }

        return $total;
    }

    private function queueLivenessStatus(int $runningJobs, ?int $pendingJobs, ?int $oldestPendingJobAgeSeconds): string
    {
        if ($pendingJobs === null) {
            return 'unknown';
        }

        if ($pendingJobs === 0) {
            return $runningJobs > 0 ? 'active' : 'idle';
        }

        $configuredStaleSeconds = config('capell-diagnostics.queue_monitor.stale_pending_seconds', 300);
        $staleAfterSeconds = max(1, is_numeric($configuredStaleSeconds) ? (int) $configuredStaleSeconds : 300);

        if ($oldestPendingJobAgeSeconds !== null && $oldestPendingJobAgeSeconds >= $staleAfterSeconds) {
            return 'stale';
        }

        return $runningJobs > 0 ? 'active' : 'waiting';
    }

    private function ageInSeconds(mixed $value): ?int
    {
        if (is_numeric($value)) {
            return max(0, now()->getTimestamp() - (int) $value);
        }

        if ($value instanceof CarbonInterface) {
            return max(0, (int) now()->diffInSeconds($value, true));
        }

        if (is_string($value) && trim($value) !== '') {
            return max(0, (int) now()->diffInSeconds(CarbonImmutable::parse($value), true));
        }

        return null;
    }

    /** @param list<QueuePendingStatsData> $pendingByQueue */
    private function oldestPendingAge(array $pendingByQueue): ?int
    {
        $ages = array_values(array_filter(
            array_map(static fn (QueuePendingStatsData $stats): ?int => $stats->oldestPendingJobAgeSeconds, $pendingByQueue),
            is_int(...),
        ));

        return $ages === [] ? null : max($ages);
    }
}
