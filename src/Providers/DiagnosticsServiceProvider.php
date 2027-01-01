<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Providers;

use Capell\Core\Octane\Resettable;
use Capell\Core\Support\Packages\AbstractPackageServiceProvider;
use Capell\Diagnostics\Actions\DashboardReports\DiscoverQueueMonitorQueuesAction;
use Capell\Diagnostics\Console\Commands\PruneDiagnosticsHistoryCommand;
use Capell\Diagnostics\Console\Commands\RunDiagnosticsHealthCommand;
use Capell\Diagnostics\Models\QueueMonitor;
use Capell\Diagnostics\Support\DiagnosticsAssetManager;
use Capell\Diagnostics\Support\QueueMonitorListeners;
use Capell\Diagnostics\Support\Visits\VisitMeter;
use Croustibat\FilamentJobsMonitor\FilamentJobsMonitorPlugin;
use Croustibat\FilamentJobsMonitor\Models\QueueMonitor as BaseQueueMonitor;
use Filament\Support\Assets\AssetManager;
use Illuminate\Console\Scheduling\Schedule;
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
                '2026_12_29_230000_index_queue_monitors_for_dashboard_figures',
                '2026_12_30_000010_index_the_columns_diagnostics_looks_up',
                '2026_12_31_210000_create_diagnostics_page_visits_table',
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
    protected function bootInstalledRuntime(): void
    {
        $this->measureVisits();

        $this->registerSchedule(static function (Schedule $schedule): void {
            $schedule->command('capell:diagnostics:prune')->daily()->withoutOverlapping()->onOneServer();
        });
    }

    /** Commands and queue workers answer nobody, so only a process that serves pages is timed. */
    private function measureVisits(): void
    {
        $this->app->singleton(VisitMeter::class);
        $this->app->tag([VisitMeter::class], Resettable::TAG);

        if (! $this->app->runningInConsole()) {
            $this->app->make(VisitMeter::class)->listen($this->app->make(Dispatcher::class));
        }
    }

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
