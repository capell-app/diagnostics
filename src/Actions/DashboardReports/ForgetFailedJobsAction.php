<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\DashboardReports;

use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Models\FailedJob;
use Capell\Diagnostics\Support\Dashboard\FailedJobsDashboardAttentionContributor;
use Capell\Diagnostics\Support\DiagnosticsAuthorization;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Lorisleiva\Actions\Action;

/**
 * Takes failed jobs off the list for good. Nothing is run or undone. A job that somebody else has already removed or
 * retried is not an error: it is gone from the list either way.
 *
 * @method static int run(Collection<int, FailedJob>|FailedJob $jobs)
 */
final class ForgetFailedJobsAction extends Action
{
    /** @param Collection<int, FailedJob>|FailedJob $jobs */
    public function handle(Collection|FailedJob $jobs): int
    {
        DiagnosticsAuthorization::authorize(DiagnosticsPermission::DeleteQueueHealthPage->value);

        $removed = 0;

        foreach (($jobs instanceof FailedJob ? collect([$jobs]) : $jobs)->chunk(500) as $chunk) {
            $deleted = FailedJob::query()->whereKey($chunk->map(static fn (FailedJob $job): int => $job->id)->all())->delete();
            $removed += is_int($deleted) ? $deleted : 0;
        }

        // The dashboard keeps its count for a minute; the warning goes with the jobs.
        Cache::forget(FailedJobsDashboardAttentionContributor::COUNT_CACHE_KEY);

        return $removed;
    }
}
