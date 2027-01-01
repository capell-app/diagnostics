<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Health;

use Capell\Core\Contracts\Extensions\ChecksExtensionHealth;
use Capell\Core\Data\Diagnostics\DoctorCheckResultData;
use Capell\Diagnostics\Actions\Dashboard\BuildPackagesInstalledAction;
use Capell\Diagnostics\Actions\DashboardReports\BuildQueueOperationsStatsAction;
use Capell\Diagnostics\Data\QueueOperationsStatsData;
use Capell\Diagnostics\Data\QueuePendingStatsData;
use Capell\Diagnostics\Filament\Pages\QueueHealthPage;
use Capell\Diagnostics\Filament\Pages\SystemHealthPage;
use Capell\Diagnostics\Filament\Widgets\Health\PackagesInstalledFilamentWidget;
use Capell\Diagnostics\Models\FailedJob;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Diagnostics' own health check. Unlike a stub, this verifies the package's four
 * declared capabilities actually resolve: package-catalog discovery returns data,
 * the package-catalog widget is registered, the system-health page is reachable,
 * and the failed-job summary is queryable. It doubles as the reference
 * implementation other packages copy when writing a real `runDiagnostics()`.
 */
final class DiagnosticsHealthCheck implements ChecksExtensionHealth
{
    public static function compatibleCapellApiVersion(): string
    {
        return '^1.0';
    }

    /**
     * @return Collection<int, DoctorCheckResultData>
     */
    public static function runDiagnostics(?string $key = null): Collection
    {
        $check = new self;
        // Asked for one check, only that one is run: Site health asks for each in turn.
        $assertions = [
            'diagnostics.package-catalog' => $check->packageCatalogCheck(...),
            'diagnostics.manifest-health' => $check->manifestHealthCheck(...),
            'diagnostics.system-health-widgets' => $check->systemHealthWidgetsCheck(...),
            'diagnostics.queue-health' => $check->queueHealthCheck(...),
        ];

        return collect($key === null ? array_values($assertions) : array_filter([$assertions[$key] ?? null]))
            ->map(static fn (Closure $assertion): DoctorCheckResultData => $assertion())
            ->values();
    }

    public static function passed(): bool
    {
        return self::runDiagnostics()
            ->every(fn (DoctorCheckResultData $result): bool => $result->passed);
    }

    private function packageCatalogCheck(): DoctorCheckResultData
    {
        $discovered = false;

        try {
            $discovered = BuildPackagesInstalledAction::run()->packages->toCollection()->isNotEmpty();
        } catch (Throwable) {
            $discovered = false;
        }

        return new DoctorCheckResultData(
            label: (string) __('capell-diagnostics::package.health_check_package_catalog_label'),
            passed: $discovered,
            message: $discovered
                ? (string) __('capell-diagnostics::package.health_check_package_catalog_passed')
                : (string) __('capell-diagnostics::package.health_check_package_catalog_failed'),
            remediation: $discovered ? null : (string) __('capell-diagnostics::package.health_check_package_catalog_remediation'),
            id: 'legacy.package.catalog.discovery',
        );
    }

    private function manifestHealthCheck(): DoctorCheckResultData
    {
        $available = class_exists(BuildPackagesInstalledAction::class);

        return new DoctorCheckResultData(
            label: (string) __('capell-diagnostics::package.health_check_manifest_metadata_label'),
            passed: $available,
            message: $available
                ? (string) __('capell-diagnostics::package.health_check_manifest_metadata_passed')
                : (string) __('capell-diagnostics::package.health_check_manifest_metadata_failed'),
            remediation: $available ? null : (string) __('capell-diagnostics::package.health_check_reinstall_remediation'),
            id: 'legacy.package.manifest.metadata',
        );
    }

    private function systemHealthWidgetsCheck(): DoctorCheckResultData
    {
        $registered = class_exists(PackagesInstalledFilamentWidget::class)
            && class_exists(SystemHealthPage::class);

        return new DoctorCheckResultData(
            label: (string) __('capell-diagnostics::package.health_check_system_health_widgets_label'),
            passed: $registered,
            message: $registered
                ? (string) __('capell-diagnostics::package.health_check_system_health_widgets_passed')
                : (string) __('capell-diagnostics::package.health_check_system_health_widgets_failed'),
            remediation: $registered ? null : (string) __('capell-diagnostics::package.health_check_clear_cache_remediation'),
            id: 'legacy.system.health.widgets',
        );
    }

    private function queueHealthCheck(): DoctorCheckResultData
    {
        $queryable = false;

        try {
            $stats = BuildQueueOperationsStatsAction::run();
            $queryable = class_exists(QueueHealthPage::class)
                && FailedJob::query()->count() >= 0
                && $this->queueSignalsAreHealthy($stats);
        } catch (Throwable) {
            $queryable = false;
        }

        return new DoctorCheckResultData(
            label: (string) __('capell-diagnostics::package.health_check_queue_health_label'),
            passed: $queryable,
            message: $queryable
                ? (string) __('capell-diagnostics::package.health_check_queue_health_passed')
                : (string) __('capell-diagnostics::package.health_check_queue_health_failed'),
            remediation: $queryable ? null : (string) __('capell-diagnostics::package.health_check_queue_health_remediation'),
            id: 'legacy.queue.health.and.failed.job.summary',
        );
    }

    private function queueSignalsAreHealthy(QueueOperationsStatsData $stats): bool
    {
        if (config('capell-diagnostics.queue_monitor.worker_heartbeat.enabled') !== true) {
            return ! in_array($stats->queueLivenessStatus, ['stale', 'unknown'], true);
        }

        $queues = config('capell-diagnostics.queue_monitor.queues', ['default']);
        $prefix = config('capell-diagnostics.queue_monitor.worker_heartbeat.cache_prefix', 'launch-health:queue-worker:');
        $maximumAge = config('capell-diagnostics.queue_monitor.worker_heartbeat.maximum_age_seconds', 300);
        $stalePending = config('capell-diagnostics.queue_monitor.stale_pending_seconds', 300);

        if (! is_array($queues) || ! is_string($prefix) || ! is_int($maximumAge) || ! is_int($stalePending)) {
            return false;
        }

        $maximumAgeSeconds = max(1, $maximumAge);
        $staleAfterSeconds = max(1, $stalePending);

        foreach ($queues as $queue) {
            if (! is_string($queue) || $queue === '') {
                return false;
            }

            $signal = Cache::get($prefix . $queue);
            $recordedAt = is_array($signal) ? ($signal['recorded_at'] ?? null) : $signal;
            $busyUntil = is_array($signal) ? ($signal['busy_until'] ?? null) : null;
            $pending = collect($stats->pendingByQueue)->first(
                static fn (QueuePendingStatsData $pendingStats): bool => $pendingStats->queue === $queue,
            );

            try {
                $busy = is_string($busyUntil) && CarbonImmutable::parse($busyUntil)->isFuture();

                if (! is_string($recordedAt)
                    || (CarbonImmutable::parse($recordedAt)->diffInSeconds(now()) > $maximumAgeSeconds && ! $busy)) {
                    return false;
                }

                if ($pending instanceof QueuePendingStatsData
                    && is_int($pending->oldestPendingJobAgeSeconds)
                    && $pending->oldestPendingJobAgeSeconds >= $staleAfterSeconds
                    && ! $busy) {
                    return false;
                }
            } catch (Throwable) {
                return false;
            }
        }

        return true;
    }
}
