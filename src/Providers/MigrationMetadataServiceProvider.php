<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Providers;

use Capell\Core\Support\Migration\MigrationRootRegistry;
use Illuminate\Support\ServiceProvider;
use Override;

final class MigrationMetadataServiceProvider extends ServiceProvider
{
    #[Override]
    public function register(): void
    {

        $this->callAfterResolving(MigrationRootRegistry::class, static function (MigrationRootRegistry $registry): void {
            $registry->register('capell-app/diagnostics', __DIR__ . '/../../database/migrations', [
                '2026_05_10_190846_01_create_command_palette_runs_table' => 'command_palette_runs',
                '2026_06_07_000001_create_diagnostics_health_snapshots_table' => 'diagnostics_health_snapshots',
            ]);
        });
    }
}
