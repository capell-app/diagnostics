<?php

declare(strict_types=1);

use Capell\Admin\Actions\Dashboard\BuildWorkFirstAttentionAction;
use Capell\Admin\Data\Dashboard\DashboardAttentionItemData;
use Capell\Core\Models\Site;
use Capell\Diagnostics\Filament\Pages\QueueHealthPage;
use Capell\Diagnostics\Models\FailedJob;
use Capell\Diagnostics\Support\Dashboard\FailedJobsDashboardAttentionContributor;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(CreatesAdminUser::class);

beforeEach(function (): void {
    Role::findOrCreate(failedJobsAttentionSuperAdminRole());
    Permission::findOrCreate('View:QueueHealthPage');
    Permission::findOrCreate('View:SiteHealthPage');
    Cache::forget(FailedJobsDashboardAttentionContributor::COUNT_CACHE_KEY);

    $failedJobSchema = Schema::connection((new FailedJob)->getConnectionName());
    $failedJobSchema->dropIfExists('failed_jobs');
    $failedJobSchema->create('failed_jobs', function (Blueprint $table): void {
        $table->id();
        $table->string('uuid')->unique();
        $table->text('connection');
        $table->text('queue');
        $table->longText('payload');
        $table->longText('exception');
        $table->timestamp('failed_at')->useCurrent();
    });
});

function failedJobsAttentionSuperAdminRole(): string
{
    $role = config('capell.roles.super_admin', 'super_admin');

    return is_string($role) ? $role : 'super_admin';
}

function failedJobsAttentionFail(string $uuid): void
{
    FailedJob::query()->create([
        'uuid' => $uuid,
        'connection' => 'database',
        'queue' => 'default',
        'payload' => json_encode(['displayName' => 'ImportSiteJob'], JSON_THROW_ON_ERROR),
        'exception' => 'Failed',
        'failed_at' => now()->subDays(30),
    ]);
}

/** @return list<DashboardAttentionItemData> */
function failedJobsAttentionItems(): array
{
    $user = auth()->user();
    throw_unless($user !== null, RuntimeException::class);

    return array_values(array_filter(
        BuildWorkFirstAttentionAction::run($user, null, null),
        fn (DashboardAttentionItemData $item): bool => $item->key === FailedJobsDashboardAttentionContributor::KEY,
    ));
}

it('lists failed background jobs once in Site needs attention, linking to the Failed tab', function (): void {
    Site::factory()->count(2)->create();
    failedJobsAttentionFail('first');
    failedJobsAttentionFail('second');
    $this->actingAs($this->createUserWithRole(failedJobsAttentionSuperAdminRole()));

    $items = failedJobsAttentionItems();

    expect($items)->toHaveCount(1)
        ->and($items[0]->urgent)->toBeTrue()
        ->and($items[0]->title)->toBe(trans_choice('capell-diagnostics::package.dashboard_failed_jobs', 2, ['count' => 2]))
        ->and($items[0]->url)->toBe(QueueHealthPage::getUrl(['tab' => 'failed']));
});

it('counts failed jobs at most once a minute', function (): void {
    Site::factory()->create();
    failedJobsAttentionFail('first');
    $this->actingAs($this->createUserWithRole(failedJobsAttentionSuperAdminRole()));

    expect(failedJobsAttentionItems()[0]->title)->toBe(trans_choice('capell-diagnostics::package.dashboard_failed_jobs', 1, ['count' => 1]));

    failedJobsAttentionFail('second');

    expect(failedJobsAttentionItems()[0]->title)->toBe(trans_choice('capell-diagnostics::package.dashboard_failed_jobs', 1, ['count' => 1]));

    $this->travel(FailedJobsDashboardAttentionContributor::COUNT_CACHE_SECONDS + 1)->seconds();

    expect(failedJobsAttentionItems()[0]->title)->toBe(trans_choice('capell-diagnostics::package.dashboard_failed_jobs', 2, ['count' => 2]));
});

it('leaves the list alone while nothing has failed, and for people who cannot open Background jobs', function (): void {
    Site::factory()->create();
    $this->actingAs($this->createUserWithRole(failedJobsAttentionSuperAdminRole()));

    expect(failedJobsAttentionItems())->toBe([]);

    failedJobsAttentionFail('only');
    Cache::forget(FailedJobsDashboardAttentionContributor::COUNT_CACHE_KEY);
    $this->actingAs($this->createUserWithPermission('View:SiteHealthPage'));

    expect(failedJobsAttentionItems())->toBe([]);
});

it('opens the tab named in ?tab= and falls back to the default tab for any other value', function (): void {
    failedJobsAttentionFail('only');
    $this->actingAs($this->createUserWithRole(failedJobsAttentionSuperAdminRole()));

    Livewire::withQueryParams(['tab' => 'failed'])
        ->test(QueueHealthPage::class)
        ->assertSet('activeTab', 'failed')
        ->assertCanSeeTableRecords(FailedJob::query()->get());

    Livewire::withQueryParams(['tab' => 'history'])
        ->test(QueueHealthPage::class)
        ->assertSet('activeTab', 'history');

    // The Waiting tab only exists on a database queue, so it is not a known tab here.
    config(['queue.default' => 'sync']);

    foreach (['pending', 'unknown'] as $tab) {
        Livewire::withQueryParams(['tab' => $tab])
            ->test(QueueHealthPage::class)
            ->assertSet('activeTab', 'failed');
    }
});

it('removes failed jobs from the list, and the warning on the dashboard with them', function (): void {
    Site::factory()->create();
    foreach (['one', 'two', 'three'] as $uuid) {
        failedJobsAttentionFail($uuid);
    }

    $this->actingAs($this->createUserWithRole(failedJobsAttentionSuperAdminRole()));
    [$one, $two, $three] = FailedJob::query()->orderBy('id')->pluck('id')->map(static fn (mixed $id): string => is_int($id) ? (string) $id : '')->all();

    expect(failedJobsAttentionItems())->toHaveCount(1);

    $page = Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'failed')
        ->mountTableAction('forget_failed', $one)
        ->assertMountedActionModalSee(__('capell-diagnostics::package.forget_failed_job_description'));

    expect(FailedJob::query()->count())->toBe(3);

    $page->callMountedTableAction()->assertNotified();

    expect(FailedJob::query()->orderBy('id')->pluck('uuid')->all())->toBe(['two', 'three']);

    // Also where trying again is switched off.
    config(['capell-diagnostics.queue_monitor.retry_enabled' => false]);

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'failed')
        ->assertTableBulkActionHidden('retry_failed_jobs')
        ->callTableBulkAction('forget_failed_jobs', [$two, $three]);

    expect(FailedJob::query()->count())->toBe(0)
        ->and(failedJobsAttentionItems())->toBe([]);
});
