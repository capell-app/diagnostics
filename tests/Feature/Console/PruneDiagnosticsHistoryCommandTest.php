<?php

declare(strict_types=1);

use Capell\Diagnostics\Actions\DashboardReports\ClearOldQueueMonitorsAction;
use Capell\Diagnostics\Actions\DashboardReports\PruneQueueMonitorsAction;
use Capell\Diagnostics\Models\QueueMonitor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** @param list<int> $daysAgo */
function recordJobsRunDaysAgo(array $daysAgo): void
{
    DB::table('queue_monitors')->insert(array_map(static fn (int $days, int $index): array => [
        'job_id' => 'job-' . $index,
        'name' => 'ImportSiteJob',
        'queue' => 'default',
        'started_at' => now()->subDays($days),
        'finished_at' => now()->subDays($days),
        'failed' => false,
        'attempt' => 1,
        'created_at' => now()->subDays($days),
        'updated_at' => now()->subDays($days),
    ], $daysAgo, array_keys($daysAgo)));
}

beforeEach(function (): void {
    QueueMonitor::query()->delete();
});

it('clears old background jobs every day without anybody signed in', function (): void {
    config(['capell-diagnostics.queue_monitor.retention_days' => 14]);
    recordJobsRunDaysAgo([400, 20, 15, 13, 1, 0]);

    expect(auth()->check())->toBeFalse();
    $this->artisan('capell:diagnostics:prune')->assertSuccessful();

    expect(QueueMonitor::query()->oldest()->pluck('job_id')->all())->toBe(['job-3', 'job-4', 'job-5']);
});

it('keeps background jobs for as long as the site is set to', function (): void {
    config(['capell-diagnostics.queue_monitor.retention_days' => 90]);
    recordJobsRunDaysAgo([100, 80, 20]);

    $this->artisan('capell:diagnostics:prune')->assertSuccessful();

    expect(QueueMonitor::query()->oldest()->pluck('job_id')->all())->toBe(['job-1', 'job-2']);
});

it('keeps every background job on a site that switched clearing off', function (): void {
    config(['capell-diagnostics.queue_monitor.prune_enabled' => false]);
    recordJobsRunDaysAgo([400, 1]);

    $this->artisan('capell:diagnostics:prune')->assertSuccessful();

    expect(QueueMonitor::query()->count())->toBe(2);
});

it('clears a long history in portions and leaves nothing old behind', function (): void {
    recordJobsRunDaysAgo([60, 50, 40, 30, 20, 2]);
    $largest = 0;
    DB::listen(static function ($query) use (&$largest): void {
        if (str_starts_with(strtolower($query->sql), 'delete')) {
            $largest = max($largest, preg_match('/limit (\d+)/i', $query->sql, $limit) === 1 ? (int) $limit[1] : PHP_INT_MAX);
        }
    });

    expect(ClearOldQueueMonitorsAction::run(14, 2))->toBe(5)
        ->and($largest)->toBe(2)
        ->and(QueueMonitor::query()->pluck('job_id')->all())->toBe(['job-5']);
});

it('still refuses the button to somebody who may not clear the history', function (): void {
    recordJobsRunDaysAgo([400]);

    expect(static fn (): mixed => PruneQueueMonitorsAction::run())->toThrow(AuthorizationException::class)
        ->and(QueueMonitor::query()->count())->toBe(1);
});
