<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Providers;

use Capell\Core\Support\Packages\AbstractPackageServiceProvider;
use Capell\Diagnostics\Actions\DashboardReports\DiscoverQueueMonitorQueuesAction;
use Capell\Diagnostics\Console\Commands\PruneDiagnosticsHistoryCommand;
use Capell\Diagnostics\Console\Commands\RunDiagnosticsHealthCommand;
use Capell\Diagnostics\Models\QueueMonitor;
use Capell\Diagnostics\Support\DiagnosticsAssetManager;
use Capell\Diagnostics\Support\QueueMonitorListeners;
use Croustibat\FilamentJobsMonitor\FilamentJobsMonitorPlugin;
use Croustibat\FilamentJobsMonitor\Models\QueueMonitor as BaseQueueMonitor;
use Filament\Support\Assets\AssetManager;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Events\Dispatcher;
use Override;
use Spatie\LaravelPackageTools\Package;

final class DiagnosticsServiceProvider extends AbstractPackageServiceProvider
{
    public static string $name = 'capell-diagnostics';

    public static string $packageName = 'capell-app/diagnostics';

    #[Override]
    public function configurePackage(Package $package): void
    {
        $package
            ->name(self::$name)
            ->hasConfigFile(self::$name)
            ->hasTranslations()
            ->hasViews(self::$name)
            ->hasCommands([RunDiagnosticsHealthCommand::class, PruneDiagnosticsHistoryCommand::class])
            ->hasMigrations([
                '2026_05_10_190846_01_create_command_palette_runs_table',
                '2026_05_29_000001_create_queue_monitors_table',
                '2026_06_07_000001_create_diagnostics_health_snapshots_table',
                '2026_07_10_000001_encrypt_command_palette_parameters',
                '2026_09_29_120000_remove_implicit_timestamp_updates_from_diagnostics',
            ]);
    }

    #[Override]
    public function registeringPackage(): void
    {
        parent::registeringPackage();

        $this->app->bind(BaseQueueMonitor::class, QueueMonitor::class);

        // Keep the upstream jobs monitor stylesheet off every admin page; see DiagnosticsAssetManager.
        $this->app->extend(AssetManager::class, static fn (AssetManager $assets): AssetManager => $assets instanceof DiagnosticsAssetManager
            ? $assets
            : new DiagnosticsAssetManager);
    }

    #[Override]
    public function packageBooted(): void
    {
        // The upstream telemetry collector must also use Capell's configuration before installation.
        $this->configureUpstreamQueueMonitor();

        // Once every provider has booted, so the jobs monitor has added its listeners.
        $this->app->booted(static fn (Application $app) => QueueMonitorListeners::followExtensionState($app->make(Dispatcher::class)));
    }

    #[Override]
    protected function bootInstalledRuntime(): void {}

    private function configureUpstreamQueueMonitor(): void
    {
        // croustibat/filament-jobs-monitor remains the telemetry collector; Capell owns the Diagnostics UX.
        config([
            'filament-jobs-monitor.resources.enabled' => false,
            'filament-jobs-monitor.resources.navigation_count_badge' => false,
            'filament-jobs-monitor.resources.navigation_group' => null,
            'filament-jobs-monitor.pruning.enabled' => (bool) config('capell-diagnostics.queue_monitor.prune_enabled', true),
            'filament-jobs-monitor.pruning.retention_days' => (int) config('capell-diagnostics.queue_monitor.retention_days', 14),
            'filament-jobs-monitor.queues' => DiscoverQueueMonitorQueuesAction::run(),
        ]);

        FilamentJobsMonitorPlugin::get()
            ->enableNavigation(false)
            ->navigationCountBadge(false);
    }
}
