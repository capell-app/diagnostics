<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\DashboardReports;

use Capell\Core\Exceptions\RefusedWithReasonException;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Models\PendingQueueJob;
use Capell\Diagnostics\Support\DiagnosticsAuthorization;
use Lorisleiva\Actions\Action;

/** @method static int run(PendingQueueJob|int $job) */
final class DeletePendingQueueJobAction extends Action
{
    public function handle(PendingQueueJob|int $job): int
    {
        DiagnosticsAuthorization::authorize(DiagnosticsPermission::DeleteQueueHealthPage->value);

        $pendingJob = $job instanceof PendingQueueJob ? $job : PendingQueueJob::query()->find($job);

        throw_unless($pendingJob instanceof PendingQueueJob, RefusedWithReasonException::class, __('capell-diagnostics::package.pending_job_not_found'));

        $id = (int) $pendingJob->getKey();
        $deleted = $pendingJob->newModelQuery()
            ->whereKey($id)
            ->whereNull('reserved_at')
            ->delete();

        throw_unless($deleted === 1, RefusedWithReasonException::class, __('capell-diagnostics::package.pending_job_removal_refused'));

        return $id;
    }
}
