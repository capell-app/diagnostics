<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\DashboardReports;

use Capell\Core\Exceptions\RefusedWithReasonException;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Models\FailedJob;
use Capell\Diagnostics\Support\DiagnosticsAuthorization;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Lorisleiva\Actions\Action;
use RuntimeException;

final class RetryFailedJobAction extends Action
{
    public function handle(FailedJob|string $job): string
    {
        DiagnosticsAuthorization::authorize(DiagnosticsPermission::ExecuteQueueHealthPage->value);

        $uuid = $job instanceof FailedJob ? $job->uuid : $job;

        throw_if(! is_string($uuid) || $uuid === '', RuntimeException::class, 'Failed job UUID is missing.');

        throw_unless(Schema::connection((new FailedJob)->getConnectionName())->hasTable((new FailedJob)->getTable()), RefusedWithReasonException::class, (string) __('capell-diagnostics::package.failed_job_gone'));

        throw_unless(FailedJob::query()->where('uuid', $uuid)->exists(), RefusedWithReasonException::class, (string) __('capell-diagnostics::package.failed_job_gone'));

        Artisan::call('queue:retry', ['id' => [$uuid]]);

        return $uuid;
    }
}
