<?php

declare(strict_types=1);

use Capell\Diagnostics\Filament\Pages\QueueHealthPage;
use Capell\Diagnostics\Models\PendingQueueJob;
use Capell\Diagnostics\Models\QueueMonitor;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

uses(CreatesAdminUser::class);

beforeEach(function (): void {
    config([
        'queue.default' => 'database',
        'capell-diagnostics.queue_monitor.stale_pending_seconds' => 300,
    ]);

    Schema::dropIfExists('jobs');
    Schema::create('jobs', function (Blueprint $table): void {
        $table->id();
        $table->string('queue')->index();
        $table->longText('payload');
        $table->unsignedTinyInteger('attempts');
        $table->unsignedInteger('reserved_at')->nullable();
        $table->unsignedInteger('available_at');
        $table->unsignedInteger('created_at');
    });

    Schema::dropIfExists('failed_jobs');
    Schema::create('failed_jobs', function (Blueprint $table): void {
        $table->id();
        $table->string('uuid')->unique();
        $table->text('connection');
        $table->text('queue');
        $table->longText('payload');
        $table->longText('exception');
        $table->timestamp('failed_at')->useCurrent();
    });

    $superAdminRole = config('capell.roles.super_admin', 'super_admin');
    $superAdminRole = is_string($superAdminRole) ? $superAdminRole : 'super_admin';
    Role::findOrCreate($superAdminRole);

    $this->actingAs($this->createUserWithRole($superAdminRole));
});

function queueWaitingJob(string $class, int $queuedSecondsAgo, bool $reserved = false, ?int $dueSecondsAgo = null): void
{
    DB::table('jobs')->insert([
        'queue' => 'default',
        'payload' => json_encode(['displayName' => $class, 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call'], JSON_THROW_ON_ERROR),
        'attempts' => 0,
        'reserved_at' => $reserved ? now()->timestamp : null,
        'available_at' => now()->subSeconds($dueSecondsAgo ?? $queuedSecondsAgo)->timestamp,
        'created_at' => now()->subSeconds($queuedSecondsAgo)->timestamp,
    ]);
}

function queueFailedJob(string $class): void
{
    DB::table('failed_jobs')->insert([
        'uuid' => (string) Str::uuid(),
        'connection' => 'database',
        'queue' => 'default',
        'payload' => json_encode(['displayName' => $class], JSON_THROW_ON_ERROR),
        'exception' => 'RuntimeException: Mail server refused the connection.',
        'failed_at' => now()->subMinutes(2),
    ]);
}

it('opens on the waiting tab with counts on the waiting and failed tabs', function (): void {
    queueWaitingJob('App\\Actions\\ClearCachedUrlsForModelAction', 60);
    queueWaitingJob('App\\Mail\\SendOrderAdminMail', 60);
    queueFailedJob('App\\Jobs\\SendNewsletterJob');

    $page = Livewire::test(QueueHealthPage::class)->instance();
    throw_unless($page instanceof QueueHealthPage, RuntimeException::class, 'Expected the QueueHealthPage component.');
    $tabs = $page->getTabs();

    expect($page->activeTab)->toBe('pending')
        ->and(array_keys($tabs))->toBe(['pending', 'failed', 'history'])
        ->and($tabs['pending']->getLabel())->toBe('Waiting')
        ->and($tabs['pending']->getBadge())->toBe('2')
        ->and($tabs['failed']->getBadge())->toBe('1');
});

it('groups waiting jobs of the same kind under a readable name with a count and a relative date', function (): void {
    foreach (range(1, 9) as $ignored) {
        queueWaitingJob('App\\Actions\\ClearCachedUrlsForModelAction', 180);
    }

    queueWaitingJob('App\\Mail\\SendOrderAdminMail', 180);

    Livewire::test(QueueHealthPage::class)
        ->assertSeeText('Clear cached urls for model')
        ->assertSeeText('9 jobs')
        ->assertSeeText('Send order admin mail')
        ->assertSeeText('1 job')
        ->assertSeeText('3 minutes ago')
        ->assertDontSeeText('Available at');
});

it('shows failed jobs with their reason on the failed tab', function (): void {
    queueFailedJob('App\\Jobs\\SendNewsletterJob');

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'failed')
        ->assertCountTableRecords(1)
        ->assertSeeText('Send newsletter')
        ->assertSeeText('Mail server refused the connection.');
});

it('says plainly when waiting jobs are not being processed', function (): void {
    queueWaitingJob('App\\Actions\\ClearCachedUrlsForModelAction', 3600);

    Livewire::test(QueueHealthPage::class)
        ->assertSeeText("Jobs aren't being processed")
        ->assertSeeText('php artisan queue:work');
});

it('hides the worker notice while waiting jobs are recent', function (): void {
    queueWaitingJob('App\\Actions\\ClearCachedUrlsForModelAction', 30);

    expect(PendingQueueJob::query()->count())->toBe(1);

    Livewire::test(QueueHealthPage::class)
        ->assertSeeText('Clear cached urls for model')
        ->assertDontSeeText("Jobs aren't being processed");
});

it('counts only jobs of exactly the same class in a group', function (): void {
    foreach (range(1, 3) as $ignored) {
        queueWaitingJob('App\\Jobs\\SendEmail', 60);
    }

    foreach (range(1, 4) as $ignored) {
        queueWaitingJob('App\\Jobs\\ResendEmail', 60);
    }

    queueWaitingJob('App\\Jobs\\Bulk\\SendEmail', 60);

    Livewire::test(QueueHealthPage::class)
        ->assertSeeText('3 jobs')
        ->assertSeeText('4 jobs')
        ->assertDontSeeText('8 jobs')
        ->assertDontSeeText('7 jobs');
});

it('keeps every job of one kind in a single group whatever their age', function (): void {
    queueWaitingJob('App\\Actions\\ClearCachedUrlsForModelAction', 180);
    queueWaitingJob('App\\Mail\\SendOrderAdminMail', 3600);
    queueWaitingJob('App\\Actions\\ClearCachedUrlsForModelAction', 90000);

    $html = Livewire::test(QueueHealthPage::class)->html();

    expect(substr_count($html, '2 jobs'))->toBe(1);
});

it('does not raise the worker notice for an old job a worker is running', function (): void {
    queueWaitingJob('App\\Jobs\\ImportCatalogueJob', 3600, reserved: true);

    Livewire::test(QueueHealthPage::class)
        ->assertSeeText('Import catalogue')
        ->assertDontSeeText("Jobs aren't being processed");
});

it('does not raise the worker notice while a worker works through a backlog', function (): void {
    queueWaitingJob('App\\Jobs\\SendNewsletterJob', 60, reserved: true);
    queueWaitingJob('App\\Jobs\\SendNewsletterJob', 3600);

    Livewire::test(QueueHealthPage::class)
        ->assertDontSeeText("Jobs aren't being processed");
});

it('ages waiting jobs from when they became due, not when they were dispatched', function (): void {
    queueWaitingJob('App\\Jobs\\SendReminderJob', 3600, dueSecondsAgo: 30);
    queueWaitingJob('App\\Jobs\\SendReminderJob', 3600, dueSecondsAgo: -600);

    Livewire::test(QueueHealthPage::class)
        ->assertDontSeeText("Jobs aren't being processed");
});

it('groups waiting jobs by job and clears the grouping on history when switching tabs', function (): void {
    queueWaitingJob('App\\Actions\\ClearCachedUrlsForModelAction', 60);
    queueWaitingJob('App\\Actions\\ClearCachedUrlsForModelAction', 60);

    $component = Livewire::test(QueueHealthPage::class);
    expect($component->get('tableGrouping'))->toBe('job:asc');

    $component->set('activeTab', 'history');
    expect($component->get('tableGrouping'))->toBeNull();

    $component->set('activeTab', 'pending')->assertSeeText('2 jobs');
    expect($component->get('tableGrouping'))->toBe('job:asc');
});

it('does not raise the worker notice between jobs while the monitor saw a worker recently', function (): void {
    queueWaitingJob('App\\Jobs\\SendNewsletterJob', 3600);
    QueueMonitor::query()->create([
        'job_id' => 'recent-run',
        'name' => 'App\\Jobs\\SendNewsletterJob',
        'queue' => 'default',
        'started_at' => now()->subSeconds(5),
        'finished_at' => now()->subSeconds(4),
        'failed' => false,
        'attempt' => 1,
    ]);

    Livewire::test(QueueHealthPage::class)
        ->assertDontSeeText("Jobs aren't being processed");
});

it('raises the worker notice for a job left reserved by a worker that died', function (): void {
    queueWaitingJob('App\\Jobs\\ImportCatalogueJob', 3600);
    DB::table('jobs')->update(['reserved_at' => now()->subHour()->timestamp]);

    Livewire::test(QueueHealthPage::class)
        ->assertSeeText("Jobs aren't being processed");
});

it('hides the failed count when nothing has failed', function (): void {
    $page = Livewire::test(QueueHealthPage::class)->instance();
    throw_unless($page instanceof QueueHealthPage, RuntimeException::class, 'Expected the QueueHealthPage component.');

    expect($page->getTabs()['failed']->getBadge())->toBeNull();
});
