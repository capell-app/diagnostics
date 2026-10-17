<?php

declare(strict_types=1);

use Capell\Admin\Enums\DashboardEnum;
use Capell\Admin\Facades\CapellAdmin;
use Capell\Core\Actions\InstallPackageAction;
use Capell\Core\Actions\RuntimeRefresh\RefreshInstalledPackageRuntimeAction;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Testing\Contracts\InstalledRuntimeContract;
use Capell\Diagnostics\Filament\Pages\DiagnosticsPage;
use Capell\Diagnostics\Models\QueueMonitor;
use Capell\Diagnostics\Providers\AdminServiceProvider;
use Capell\Diagnostics\Providers\DiagnosticsServiceProvider;
use Capell\Tests\Support\InstalledRuntimeParity;
use Capell\Tests\Support\InstalledRuntimeState;
use Capell\Tests\Support\InstalledRuntimeTestCase;
use Croustibat\FilamentJobsMonitor\Models\QueueMonitor as BaseQueueMonitor;
use Illuminate\Foundation\Application;

it('matches fresh installed boot after in-process installation and repeated refresh', function (): void {
    InstalledRuntimeParity::assertPackage('diagnostics');
});

it('activates preloaded admin surfaces once while retaining pre-install telemetry and palette providers', function (): void {
    InstalledRuntimeState::run(static function (): void {
        /** @return array<string, mixed> */
        $snapshot = static fn (): array => [
            'pages' => array_values(array_filter(CapellAdmin::getAdminSurfaceRegistry()->pages(), static fn (string $page): bool => str_starts_with($page, 'Capell\\Diagnostics\\'))),
            'mainWidgets' => CapellAdmin::getDashboardFilamentWidgets(DashboardEnum::Main),
            'healthWidgets' => CapellAdmin::getDashboardFilamentWidgets(DashboardEnum::SystemHealth),
        ];

        InstalledRuntimeContract::assertParity(
            provider: DiagnosticsServiceProvider::class,
            boot: static fn (bool $installed): Application => InstalledRuntimeTestCase::boot(InstalledRuntimeParity::manifest('diagnostics'), $installed, sourceRoot: dirname(__DIR__, 3)),
            snapshot: $snapshot,
            install: static function (Application $app): void {
                InstalledRuntimeTestCase::prepareLateInstallMigrations($app);
                InstallPackageAction::run(CapellCore::getPackage(DiagnosticsServiceProvider::$packageName));
            },
            refresh: static function (): void {
                $package = CapellCore::getPackage(DiagnosticsServiceProvider::$packageName);
                RefreshInstalledPackageRuntimeAction::run($package);
                RefreshInstalledPackageRuntimeAction::run($package);
            },
            assertAbsent: static function (Application $app) use ($snapshot): void {
                expect($app->getProvider(AdminServiceProvider::class))->toBeInstanceOf(AdminServiceProvider::class)
                    ->and($snapshot()['pages'])->toBe([])
                    ->and($app->make(BaseQueueMonitor::class)::class)->toBe(QueueMonitor::class)
                    ->and(config('filament-jobs-monitor.resources.enabled'))->toBeFalse()
                    ->and(iterator_to_array($app->tagged('capell.diagnostics.command-palette-provider')))->toHaveCount(2);
            },
            assertDeclared: static function () use ($snapshot): void {
                expect($snapshot()['pages'])->toHaveCount(5)->toContain(DiagnosticsPage::class);
            },
        );
    });
});
