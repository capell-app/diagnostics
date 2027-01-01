<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\DashboardReports;

use Capell\Diagnostics\Models\QueueMonitor;
use Illuminate\Support\Facades\Schema;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use UnexpectedValueException;

/**
 * Clears the history of background jobs that is older than the site keeps it. It asks for no permission, so only the
 * daily command and {@see PruneQueueMonitorsAction}, which does ask, may call it.
 *
 * @method static int run(int|null $retentionDays = null, int $portion = 1000)
 */
final class ClearOldQueueMonitorsAction
{
    use AsFake;
    use AsObject;

    /** Deletes in portions, oldest first: a busy site has a million rows, and one delete would lock out the jobs that write here. */
    public function handle(?int $retentionDays = null, int $portion = 1000): int
    {
        $model = new QueueMonitor;

        if (! Schema::connection($model->getConnectionName())->hasTable($model->getTable())) {
            return 0;
        }

        $configured = config('capell-diagnostics.queue_monitor.retention_days', 14);
        $cutoff = now()->subDays(max(1, $retentionDays ?? (is_numeric($configured) ? (int) $configured : 14)));
        $portion = max(1, $portion);
        $total = 0;

        do {
            $deleted = QueueMonitor::query()
                ->withoutGlobalScopes()
                ->where('created_at', '<', $cutoff)
                ->oldest('created_at')
                ->limit($portion)
                ->delete();

            throw_unless(is_int($deleted), UnexpectedValueException::class, 'Expected an integer deleted job count.');
            $total += $deleted;
        } while ($deleted >= $portion);

        return $total;
    }
}
