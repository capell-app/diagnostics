<?php

declare(strict_types=1);

use Capell\Diagnostics\Actions\DashboardReports\FormatQueueJobNameAction;
use Capell\Diagnostics\Filament\Pages\QueueHealthPage;
use Capell\Diagnostics\Models\FailedJob;
use Capell\Diagnostics\Models\PendingQueueJob;
use Capell\Diagnostics\Models\QueueMonitor;
use Capell\Diagnostics\Tests\Fixtures\PreparesDiagnosticsFixtureTables;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(CreatesAdminUser::class, PreparesDiagnosticsFixtureTables::class);

beforeEach(function (): void {
    Role::findOrCreate(config('capell.roles.super_admin', 'super_admin'));
    Permission::findOrCreate('View:DiagnosticsPage');
    Permission::findOrCreate('View:QueueHealthPage');
    Permission::findOrCreate('Execute:QueueHealthPage');
    Permission::findOrCreate('Delete:QueueHealthPage');
});

it('does not allow unrelated diagnostics view permission to view queue health', function (): void {
    $user = $this->createUserWithPermission('View:DiagnosticsPage');

    $this->actingAs($user);

    expect(QueueHealthPage::canAccess())->toBeFalse();
});

it('allows super admins to view queue health', function (): void {
    $user = $this->createUserWithRole(config('capell.roles.super_admin', 'super_admin'));

    $this->actingAs($user);

    expect(QueueHealthPage::canAccess())->toBeTrue();
});

it('renders queue operations for super admins', function (): void {
    $user = $this->createUserWithRole(config('capell.roles.super_admin', 'super_admin'));

    $this->actingAs($user);

    Livewire::test(QueueHealthPage::class)->assertOk();
});

it('uses filter-safe empty-state copy when a status filter excludes existing queue history', function (): void {
    $monitor = QueueMonitor::query()->create([
        'job_id' => 'history-succeeded-empty-state',
        'name' => 'ImportSiteJob',
        'queue' => 'imports',
        'started_at' => now()->subMinute(),
        'finished_at' => now(),
        'failed' => false,
        'attempt' => 1,
        'progress' => 100,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    $superAdminRole = config('capell.roles.super_admin', 'super_admin');
    $superAdminRole = is_string($superAdminRole) ? $superAdminRole : 'super_admin';

    $user = $this->createUserWithRole($superAdminRole);

    $this->actingAs($user);

    $component = Livewire::test(QueueHealthPage::class)
        ->filterTable('status', 'failed')
        ->assertCountTableRecords(0);
    $page = $component->instance();
    throw_unless($page instanceof QueueHealthPage, RuntimeException::class, 'Expected the QueueHealthPage component.');

    expect($monitor->exists)->toBeTrue()
        ->and($page->getTable()->getEmptyStateHeading())->toBe('No jobs match your search or filters')
        ->and($page->getTable()->getEmptyStateDescription())
        ->toBe('Clear the search or filters to see every job.');
});

it('allows users with queue health view permission to view queue health', function (): void {
    $user = $this->createUserWithPermission('View:QueueHealthPage');

    $this->actingAs($user);

    expect(QueueHealthPage::canAccess())->toBeTrue();
});

it('only exposes pending jobs tab when the database queue table is available', function (): void {
    config(['queue.default' => 'sync']);

    expect((new QueueHealthPage)->shouldShowPendingJobsTab())->toBeFalse();

    config(['queue.default' => 'database']);

    config(['queue.connections.database.table' => 'diagnostics_missing_jobs']);

    expect((new QueueHealthPage)->shouldShowPendingJobsTab())->toBeFalse();

    config(['queue.connections.database.table' => 'jobs']);

    expect((new QueueHealthPage)->shouldShowPendingJobsTab())->toBeTrue();
});

it('filters pending database queue jobs by unix timestamp date ranges', function (): void {
    config(['queue.default' => 'database']);

    DB::table('jobs')->insert([
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'VisiblePendingJob'], JSON_THROW_ON_ERROR),
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => now()->timestamp,
        'created_at' => now()->setTime(10, 0)->timestamp,
    ]);

    DB::table('jobs')->insert([
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'HiddenPendingJob'], JSON_THROW_ON_ERROR),
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => now()->subDay()->timestamp,
        'created_at' => now()->subDay()->timestamp,
    ]);

    $visibleJob = PendingQueueJob::query()->where('payload', 'like', '%VisiblePendingJob%')->firstOrFail();
    $hiddenJob = PendingQueueJob::query()->where('payload', 'like', '%HiddenPendingJob%')->firstOrFail();

    $user = $this->createUserWithRole(config('capell.roles.super_admin', 'super_admin'));

    $this->actingAs($user);

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'pending')
        ->filterTable('date_range', [
            'from' => now()->toDateString(),
            'until' => now()->toDateString(),
        ])
        ->assertCanSeeTableRecords([$visibleJob])
        ->assertCanNotSeeTableRecords([$hiddenJob]);
});

it('filters tracked queue history by status queue date and job class', function (): void {
    $succeededMonitor = QueueMonitor::query()->create([
        'job_id' => 'history-succeeded',
        'name' => 'ImportSiteJob',
        'queue' => 'imports',
        'started_at' => now()->subDays(2),
        'finished_at' => now()->subDays(2)->addMinutes(3),
        'failed' => false,
        'attempt' => 1,
        'progress' => 100,
        'created_at' => now()->subDays(2),
        'updated_at' => now()->subDays(2),
    ]);
    $failedMonitor = QueueMonitor::query()->create([
        'job_id' => 'history-failed',
        'name' => 'SendNewsletterJob',
        'queue' => 'mail',
        'started_at' => now()->subDay(),
        'finished_at' => now()->subDay()->addMinute(),
        'failed' => true,
        'attempt' => 2,
        'progress' => 80,
        'exception_message' => 'SMTP rejected the recipient.',
        'created_at' => now()->subDay(),
        'updated_at' => now()->subDay(),
    ]);
    $runningMonitor = QueueMonitor::query()->create([
        'job_id' => 'history-running',
        'name' => 'RefreshSearchIndexJob',
        'queue' => 'search',
        'started_at' => now(),
        'finished_at' => null,
        'failed' => false,
        'attempt' => 1,
        'progress' => 25,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $user = $this->createUserWithRole(config('capell.roles.super_admin', 'super_admin'));

    $this->actingAs($user);

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'history')
        ->filterTable('status', 'failed')
        ->assertCanSeeTableRecords([$failedMonitor])
        ->assertCanNotSeeTableRecords([$succeededMonitor, $runningMonitor]);

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'history')
        ->filterTable('queue', 'imports')
        ->assertCanSeeTableRecords([$succeededMonitor])
        ->assertCanNotSeeTableRecords([$failedMonitor, $runningMonitor]);

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'history')
        ->filterTable('job_class', ['name' => 'SearchIndex'])
        ->assertCanSeeTableRecords([$runningMonitor])
        ->assertCanNotSeeTableRecords([$succeededMonitor, $failedMonitor]);

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'history')
        ->filterTable('date_range', [
            'from' => now()->subDay()->toDateString(),
            'until' => now()->subDay()->toDateString(),
        ])
        ->assertCanSeeTableRecords([$failedMonitor])
        ->assertCanNotSeeTableRecords([$succeededMonitor, $runningMonitor]);
});

it('filters failed queue jobs by status date and payload job class', function (): void {

    $visibleFailedJob = FailedJob::query()->create([
        'uuid' => 'visible-failed-job',
        'connection' => 'database',
        'queue' => 'imports',
        'payload' => json_encode(['displayName' => 'ImportSiteJob'], JSON_THROW_ON_ERROR),
        'exception' => 'Import failed',
        'failed_at' => now()->subDay(),
    ]);
    $hiddenFailedJob = FailedJob::query()->create([
        'uuid' => 'hidden-failed-job',
        'connection' => 'database',
        'queue' => 'mail',
        'payload' => json_encode(['displayName' => 'SendNewsletterJob'], JSON_THROW_ON_ERROR),
        'exception' => 'Mail failed',
        'failed_at' => now()->subDays(3),
    ]);

    $user = $this->createUserWithRole(config('capell.roles.super_admin', 'super_admin'));

    $this->actingAs($user);

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'failed')
        ->filterTable('status', 'failed')
        ->filterTable('job_class', ['name' => 'ImportSite'])
        ->filterTable('date_range', [
            'from' => now()->subDay()->toDateString(),
            'until' => now()->subDay()->toDateString(),
        ])
        ->assertCanSeeTableRecords([$visibleFailedJob])
        ->assertCanNotSeeTableRecords([$hiddenFailedJob]);

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'failed')
        ->filterTable('status', 'pending')
        ->assertCanNotSeeTableRecords([$visibleFailedJob, $hiddenFailedJob]);
});

it('filters pending database queue jobs by processing status and payload job class', function (): void {
    config(['queue.default' => 'database']);
    config(['capell-diagnostics.queue_monitor.queues' => ['imports', 'mail', 'search']]);

    DB::table('jobs')->insert([
        'queue' => 'imports',
        'payload' => json_encode(['displayName' => 'ProcessImportJob'], JSON_THROW_ON_ERROR),
        'attempts' => 1,
        'reserved_at' => now()->timestamp,
        'available_at' => now()->timestamp,
        'created_at' => now()->timestamp,
    ]);
    DB::table('jobs')->insert([
        'queue' => 'mail',
        'payload' => json_encode(['displayName' => 'SendDigestJob'], JSON_THROW_ON_ERROR),
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => now()->addHour()->timestamp,
        'created_at' => now()->timestamp,
    ]);
    DB::table('jobs')->insert([
        'queue' => 'search',
        'payload' => json_encode(['displayName' => 'RefreshIndexJob'], JSON_THROW_ON_ERROR),
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => now()->subMinute()->timestamp,
        'created_at' => now()->timestamp,
    ]);

    $user = $this->createUserWithRole(config('capell.roles.super_admin', 'super_admin'));

    $this->actingAs($user);

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'pending')
        ->filterTable('status', 'processing')
        ->filterTable('job_class', ['name' => 'ProcessImport'])
        ->assertSee('ProcessImportJob')
        ->assertDontSee('SendDigestJob')
        ->assertDontSee('RefreshIndexJob');

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'pending')
        ->filterTable('status', 'delayed')
        ->assertSee('SendDigestJob')
        ->assertDontSee('ProcessImportJob')
        ->assertDontSee('RefreshIndexJob');

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'pending')
        ->filterTable('status', 'pending')
        ->assertSee('RefreshIndexJob')
        ->assertDontSee('ProcessImportJob')
        ->assertDontSee('SendDigestJob');
});

it('only exposes bulk retry on the failed jobs tab', function (): void {
    $user = $this->createUserWithRole(config('capell.roles.super_admin', 'super_admin'));

    $this->actingAs($user);

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'history')
        ->assertTableBulkActionHidden('retry_failed_jobs')
        ->set('activeTab', 'failed')
        ->assertTableBulkActionVisible('retry_failed_jobs');
});

it('hides queue mutation actions from read-only diagnostics viewers', function (): void {
    config(['queue.default' => 'database']);
    config(['capell-diagnostics.queue_monitor.queues' => ['default']]);

    $failedJob = FailedJob::query()->create([
        'uuid' => 'read-only-failed-job',
        'connection' => 'database',
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'ReadOnlyFailedJob'], JSON_THROW_ON_ERROR),
        'exception' => 'Failed',
        'failed_at' => now(),
    ]);
    $pendingJob = PendingQueueJob::query()->create([
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'ReadOnlyPendingJob'], JSON_THROW_ON_ERROR),
        'attempts' => 0,
        'reserved_at' => null,
        'available_at' => now()->timestamp,
        'created_at' => now()->timestamp,
    ]);

    $user = $this->createUserWithPermission('View:QueueHealthPage');

    $this->actingAs($user);

    expect(QueueHealthPage::canAccess())->toBeTrue();

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'failed')
        ->assertTableActionHidden('retry', record: (string) $failedJob->getKey())
        ->assertTableBulkActionHidden('retry_failed_jobs');

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'pending')
        ->assertTableActionHidden('delete_pending', record: (string) $pendingJob->getKey());
});

it('says no jobs are waiting when the queue is empty', function (): void {
    $this->actingAs($this->createUserWithRole('super_admin'));

    Livewire::test(QueueHealthPage::class)
        ->assertOk()
        ->assertSeeText('No jobs waiting')
        ->assertDontSeeText('No jobs match your search or filters');
});

function queueHealthSuperAdminRole(): string
{
    $role = config('capell.roles.super_admin', 'super_admin');

    return is_string($role) ? $role : 'super_admin';
}

function queueHealthRetryAllFixture(): void
{

    foreach (['import-1' => 'ImportSiteJob', 'import-2' => 'ImportSiteJob', 'newsletter-1' => 'SendNewsletterJob'] as $uuid => $job) {
        FailedJob::query()->create([
            'uuid' => $uuid,
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => $job], JSON_THROW_ON_ERROR),
            'exception' => 'Failed',
            'failed_at' => now(),
        ]);
    }
}

it('retries every failed job of one kind from Retry all and leaves the other kinds', function (): void {
    queueHealthRetryAllFixture();
    $this->actingAs($this->createUserWithRole(queueHealthSuperAdminRole()));

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'failed')
        ->assertTableActionVisible('retry_all_failed_jobs')
        ->mountTableAction('retry_all_failed_jobs')
        ->assertMountedActionModalSee(__('capell-diagnostics::package.retry_all_failed_jobs_kind', [
            'job' => resolve(FormatQueueJobNameAction::class)->handle('ImportSiteJob'),
            'count' => 2,
        ]))
        ->assertMountedActionModalSee(__('capell-diagnostics::package.retry_all_failed_jobs_kind', [
            'job' => resolve(FormatQueueJobNameAction::class)->handle('SendNewsletterJob'),
            'count' => 1,
        ]));

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'failed')
        ->callTableAction('retry_all_failed_jobs', data: ['job' => 'ImportSiteJob'])
        ->assertHasNoTableActionErrors()
        ->assertNotified(__('capell-diagnostics::package.failed_jobs_retried', ['count' => 2]));

    expect(FailedJob::query()->pluck('uuid')->all())->toBe(['newsletter-1'])
        ->and(DB::table('jobs')->count())->toBe(2);
});

it('retries every failed job when Retry all is left on all kinds', function (): void {
    queueHealthRetryAllFixture();
    $this->actingAs($this->createUserWithRole(queueHealthSuperAdminRole()));

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'failed')
        ->callTableAction('retry_all_failed_jobs')
        ->assertNotified(__('capell-diagnostics::package.failed_jobs_retried', ['count' => 3]));

    expect(FailedJob::query()->count())->toBe(0);
});

it('offers Retry all only on a failed tab with failed jobs, to people who may retry', function (): void {
    queueHealthRetryAllFixture();
    $this->actingAs($this->createUserWithPermission('View:QueueHealthPage'));

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'failed')
        ->assertTableActionHidden('retry_all_failed_jobs');

    $this->actingAs($this->createUserWithRole(queueHealthSuperAdminRole()));

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'history')
        ->assertTableActionHidden('retry_all_failed_jobs');

    FailedJob::query()->delete();

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'failed')
        ->assertTableActionHidden('retry_all_failed_jobs');
});
