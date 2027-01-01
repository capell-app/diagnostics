<?php

declare(strict_types=1);

use Capell\Core\Exceptions\RefusedWithReasonException;
use Capell\Diagnostics\Actions\DashboardReports\BuildQueueOperationsStatsAction;
use Capell\Diagnostics\Actions\DashboardReports\DeletePendingQueueJobAction;
use Capell\Diagnostics\Actions\DashboardReports\DiscoverQueueMonitorQueuesAction;
use Capell\Diagnostics\Actions\DashboardReports\PruneQueueMonitorsAction;
use Capell\Diagnostics\Actions\DashboardReports\RetryFailedJobAction;
use Capell\Diagnostics\Actions\DashboardReports\RetrySelectedFailedJobsAction;
use Capell\Diagnostics\Models\FailedJob;
use Capell\Diagnostics\Models\PendingQueueJob;
use Capell\Diagnostics\Models\QueueMonitor;
use Capell\Diagnostics\Tests\Fixtures\PreparesDiagnosticsFixtureTables;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Spatie\Permission\Models\Role;

uses(PreparesDiagnosticsFixtureTables::class);

beforeEach(function (): void {
    $role = config('capell.roles.super_admin', 'super_admin');
    $role = is_string($role) ? $role : 'super_admin';
    Role::findOrCreate($role);

    QueueMonitor::query()->delete();

    $this->actingAs($this->createUserWithRole($role));
});

it('discovers configured Capell queue names', function (): void {
    config([
        'capell-diagnostics.queue_monitor.queues' => ['default', 'critical'],
        'capell-email-studio.queue' => 'mail',
        'capell-newsletter.sync.queue' => null,
        'capell-public-actions.queue' => 'webhooks',
        'migration-assistant.queue.name' => 'imports',
    ]);

    expect(DiscoverQueueMonitorQueuesAction::run())->toBe([
        'default',
        'critical',
        'mail',
        'webhooks',
        'imports',
    ]);
});

it('builds queue operation stats from grouped monitor data', function (): void {
    QueueMonitor::query()->create([
        'job_id' => 'job-1',
        'name' => 'ImportSiteJob',
        'queue' => 'imports',
        'started_at' => now()->subMinutes(5),
        'finished_at' => now()->subMinutes(3),
        'failed' => false,
        'attempt' => 1,
        'progress' => 100,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    QueueMonitor::query()->create([
        'job_id' => 'job-2',
        'name' => 'SendEmailJob',
        'queue' => 'mail',
        'started_at' => now()->subMinutes(2),
        'finished_at' => now()->subMinute(),
        'failed' => true,
        'attempt' => 2,
        'progress' => 100,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    QueueMonitor::query()->create([
        'job_id' => 'job-3',
        'name' => 'WebhookJob',
        'queue' => 'webhooks',
        'started_at' => now(),
        'finished_at' => null,
        'failed' => false,
        'attempt' => 1,
        'progress' => 25,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $stats = BuildQueueOperationsStatsAction::run(3);

    expect($stats->totalJobs)->toBe(3)
        ->and($stats->succeededJobs)->toBe(1)
        ->and($stats->failedJobs)->toBe(1)
        ->and($stats->runningJobs)->toBe(1)
        ->and($stats->dailyTotals)->toHaveCount(3)
        ->and($stats->dailyTotals[2])->toBe(3)
        ->and($stats->dailyFailures[2])->toBe(1)
        ->and($stats->averageRuntimeSeconds)->toBe(90);
});

it('reports stale pending job age when no worker appears active', function (): void {
    config([
        'capell-diagnostics.queue_monitor.queues' => ['default', 'critical'],
        'capell-diagnostics.queue_monitor.stale_pending_seconds' => 300,
    ]);

    createPendingQueueJob([
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'StalePendingJob'], JSON_THROW_ON_ERROR),
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => now()->subMinutes(10)->timestamp,
        'created_at' => now()->subMinutes(10)->timestamp,
    ]);

    expect(DB::table('jobs')->where('queue', 'default')->value('available_at'))
        ->toBeInt();

    createPendingQueueJob([
        'queue' => 'critical',
        'payload' => json_encode(['displayName' => 'FreshCriticalJob'], JSON_THROW_ON_ERROR),
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => now()->timestamp,
        'created_at' => now()->subMinute()->timestamp,
    ]);

    createPendingQueueJob([
        'queue' => 'critical',
        'payload' => json_encode(['displayName' => 'DelayedCriticalJob'], JSON_THROW_ON_ERROR),
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => now()->addHour()->timestamp,
        'created_at' => now()->subHour()->timestamp,
    ]);

    createPendingQueueJob([
        'queue' => 'critical',
        'payload' => json_encode(['displayName' => 'OrphanedReservedJob'], JSON_THROW_ON_ERROR),
        'attempts' => 1,
        'reserved_at' => now()->subMinutes(10)->timestamp,
        'available_at' => now()->subMinutes(10)->timestamp,
        'created_at' => now()->subMinutes(10)->timestamp,
    ]);

    $stats = BuildQueueOperationsStatsAction::run(1);

    expect($stats->pendingJobs)->toBe(3)
        ->and($stats->oldestPendingJobAgeSeconds)->toBeGreaterThanOrEqual(600)
        ->and($stats->pendingByQueue)->toHaveCount(2)
        ->and($stats->pendingByQueue[0]->queue)->toBe('default')
        ->and($stats->pendingByQueue[0]->pendingJobs)->toBe(1)
        ->and($stats->pendingByQueue[1]->queue)->toBe('critical')
        ->and($stats->pendingByQueue[1]->pendingJobs)->toBe(2)
        ->and($stats->queueLivenessStatus)->toBe('stale');
});

it('does not call the queue stale for a job that was planned for later or is being worked on', function (): void {
    config([
        'capell-diagnostics.queue_monitor.queues' => ['default'],
        'capell-diagnostics.queue_monitor.stale_pending_seconds' => 300,
        'queue.connections.database.retry_after' => 3600,
    ]);

    createPendingQueueJob([
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'PlannedAnHourAgoJob'], JSON_THROW_ON_ERROR),
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => now()->subSeconds(5)->timestamp,
        'created_at' => now()->subHour()->timestamp,
    ]);
    createPendingQueueJob([
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'LongImportJob'], JSON_THROW_ON_ERROR),
        'attempts' => 1,
        'reserved_at' => now()->subMinutes(10)->timestamp,
        'available_at' => now()->subMinutes(10)->timestamp,
        'created_at' => now()->subMinutes(10)->timestamp,
    ]);

    expect(BuildQueueOperationsStatsAction::run(1)->queueLivenessStatus)->toBe('waiting');
});

it('reports active queue liveness when monitored jobs are running', function (): void {
    createPendingQueueJob([
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'PendingJob'], JSON_THROW_ON_ERROR),
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => now()->timestamp,
        'created_at' => now()->timestamp,
    ]);

    QueueMonitor::query()->create([
        'job_id' => 'running-job',
        'name' => 'RunningJob',
        'queue' => 'default',
        'started_at' => now(),
        'finished_at' => null,
        'failed' => false,
        'attempt' => 1,
        'progress' => 25,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $stats = BuildQueueOperationsStatsAction::run(1);

    expect($stats->runningJobs)->toBe(1)
        ->and($stats->pendingJobs)->toBe(1)
        ->and($stats->queueLivenessStatus)->toBe('active');
});

it('retries individual and selected failed jobs by uuid', function (): void {
    FailedJob::query()->create([
        'uuid' => 'failed-job-1',
        'connection' => 'database',
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'ImportSiteJob'], JSON_THROW_ON_ERROR),
        'exception' => 'Failed',
        'failed_at' => now(),
    ]);
    FailedJob::query()->create([
        'uuid' => 'failed-job-2',
        'connection' => 'database',
        'queue' => 'mail',
        'payload' => json_encode(['displayName' => 'SendEmailJob'], JSON_THROW_ON_ERROR),
        'exception' => 'Failed',
        'failed_at' => now(),
    ]);

    expect(RetryFailedJobAction::run('failed-job-1'))->toBe('failed-job-1');

    expect(RetrySelectedFailedJobsAction::run(['failed-job-2']))->toBe([
        'failed-job-2',
    ]);
});

it('rejects retry requests for missing failed jobs', function (): void {
    expect(fn (): string => RetryFailedJobAction::run('missing-job'))
        ->toThrow(RefusedWithReasonException::class, (string) __('capell-diagnostics::package.failed_job_gone'));
});

it('deletes pending jobs and prunes old monitor records', function (): void {
    $pendingJob = createPendingQueueJob([
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'PendingJob'], JSON_THROW_ON_ERROR),
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => now()->timestamp,
        'created_at' => now()->timestamp,
    ]);

    $oldMonitor = QueueMonitor::query()->create([
        'job_id' => 'old-job',
        'name' => 'OldJob',
        'queue' => 'default',
        'started_at' => now()->subDays(20),
        'finished_at' => now()->subDays(20),
        'failed' => false,
        'attempt' => 1,
        'progress' => 100,
        'created_at' => now()->subDays(20),
        'updated_at' => now()->subDays(20),
    ]);

    $freshMonitor = QueueMonitor::query()->create([
        'job_id' => 'fresh-job',
        'name' => 'FreshJob',
        'queue' => 'default',
        'started_at' => now(),
        'finished_at' => now(),
        'failed' => false,
        'attempt' => 1,
        'progress' => 100,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(DeletePendingQueueJobAction::run($pendingJob))->toBe((int) $pendingJob->getKey())
        ->and(PendingQueueJob::query()->whereKey($pendingJob->getKey())->exists())->toBeFalse()
        ->and(PruneQueueMonitorsAction::run(14))->toBe(1)
        ->and(QueueMonitor::query()->whereKey($oldMonitor->getKey())->exists())->toBeFalse()
        ->and(QueueMonitor::query()->whereKey($freshMonitor->getKey())->exists())->toBeTrue();
});

it('reports unknown queue liveness instead of a false healthy zero when the queue driver errors', function (): void {
    config(['capell-diagnostics.queue_monitor.queues' => ['default']]);

    // No pending-jobs table: the stats fall back to the queue driver.
    config(['queue.connections.database.table' => 'diagnostics_missing_jobs']);

    Queue::shouldReceive('size')
        ->with('default')
        ->andThrow(new RuntimeException('queue driver unavailable'));

    $stats = BuildQueueOperationsStatsAction::run(1);

    expect($stats->pendingJobs)->toBeNull()
        ->and($stats->pendingByQueue[0]->pendingJobs)->toBeNull()
        ->and($stats->pendingByQueue[0]->errorMessage)->toBe('queue driver unavailable')
        ->and($stats->queueLivenessStatus)->toBe('unknown');
});

/**
 * Queue job timestamps are Unix integers in Laravel's database queue schema.
 *
 * @param  array<string, mixed>  $attributes
 */
function createPendingQueueJob(array $attributes): PendingQueueJob
{
    $id = DB::table((new PendingQueueJob)->getTable())->insertGetId($attributes);

    return PendingQueueJob::query()->findOrFail($id);
}

it('refuses to delete reserved queue work even when the supplied model is stale', function (bool $stale): void {
    $job = createPendingQueueJob([
        'queue' => 'default',
        'payload' => '{}',
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => now()->timestamp,
        'created_at' => now()->timestamp,
    ]);
    $job->getConnection()->table($job->getTable())->where('id', $job->getKey())
        ->update(['reserved_at' => now()->timestamp]);

    expect(fn (): int => DeletePendingQueueJobAction::run($stale ? $job : $job->id))
        ->toThrow(RuntimeException::class);
    expect($job->fresh()?->reserved_at)->not->toBeNull();
})->with([true, false]);

it('refuses deletion when a worker reserves the row immediately before the delete executes', function (): void {
    $job = createPendingQueueJob([
        'queue' => 'default',
        'payload' => '{}',
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => now()->timestamp,
        'created_at' => now()->timestamp,
    ]);
    $reserved = false;
    $job->getConnection()->beforeExecuting(function (string $sql) use ($job, &$reserved): void {
        if (! $reserved && str_starts_with(strtolower($sql), 'delete')) {
            $reserved = true;
            $job->getConnection()->table($job->getTable())->where('id', $job->getKey())
                ->update(['reserved_at' => now()->timestamp]);
        }
    });

    expect(fn (): int => DeletePendingQueueJobAction::run($job))->toThrow(RuntimeException::class);
    expect($reserved)->toBeTrue()
        ->and($job->fresh()?->reserved_at)->not->toBeNull();
});
