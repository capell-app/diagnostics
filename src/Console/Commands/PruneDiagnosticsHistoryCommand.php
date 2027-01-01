<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Console\Commands;

use Capell\Diagnostics\Actions\CommandPalette\PruneCommandPaletteRunsAction;
use Capell\Diagnostics\Actions\DashboardReports\ClearOldQueueMonitorsAction;
use Capell\Diagnostics\Actions\Visits\PrunePageVisitsAction;
use Illuminate\Console\Command;

final class PruneDiagnosticsHistoryCommand extends Command
{
    protected $signature = 'capell:diagnostics:prune';

    protected $description = 'Prune expired Diagnostics operational history.';

    public function handle(): int
    {
        $count = PruneCommandPaletteRunsAction::run() + PrunePageVisitsAction::run();

        if ((bool) config('capell-diagnostics.queue_monitor.prune_enabled', true)) {
            $count += ClearOldQueueMonitorsAction::run();
        }

        $this->components->info((string) __('capell-diagnostics::package.retention_pruned', ['count' => $count]));

        return self::SUCCESS;
    }
}
