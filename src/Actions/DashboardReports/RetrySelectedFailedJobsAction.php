<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\DashboardReports;

use Capell\Core\Exceptions\RefusedWithReasonException;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Models\FailedJob;
use Capell\Diagnostics\Support\DiagnosticsAuthorization;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Lorisleiva\Actions\Action;

final class RetrySelectedFailedJobsAction extends Action
{
    /**
     * @param  Collection<int, FailedJob>|array<int, FailedJob|string>|string  $jobs
     * @return list<string>
     */
    public function handle(Collection|array|string $jobs): array
    {
        DiagnosticsAuthorization::authorize(DiagnosticsPermission::ExecuteQueueHealthPage->value);

        $uuids = collect(is_string($jobs) ? [$jobs] : $jobs)
            ->map(static fn (FailedJob|string $job): ?string => $job instanceof FailedJob ? $job->uuid : $job)
            ->filter(static fn (?string $uuid): bool => is_string($uuid) && $uuid !== '')
            ->values()
            ->all();

        throw_if($uuids === [], RefusedWithReasonException::class, (string) __('capell-diagnostics::package.failed_jobs_none_selected'));

        throw_unless(Schema::connection((new FailedJob)->getConnectionName())->hasTable((new FailedJob)->getTable()), RefusedWithReasonException::class, (string) __('capell-diagnostics::package.failed_jobs_gone'));

        $existing = FailedJob::query()
            ->whereIn('uuid', $uuids)
            ->pluck('uuid')
            ->all();

        throw_if(count($existing) !== count($uuids), RefusedWithReasonException::class, (string) __('capell-diagnostics::package.failed_jobs_gone'));

        Artisan::call('queue:retry', ['id' => $uuids]);

        return array_values($existing);
    }
}
