<?php

declare(strict_types=1);

use Capell\Core\Models\Site;
use Capell\Core\Support\Diagnostics\Checks\QueueWorkerCheck;
use Capell\Diagnostics\Actions\Visits\ReadServerFactsAction;
use Capell\Diagnostics\Actions\Visits\SuggestImprovementsAction;
use Capell\Diagnostics\Data\Visits\ImprovementData;
use Capell\Diagnostics\Data\Visits\ServerFactsData;
use Capell\Diagnostics\Enums\Improvement;
use Capell\Diagnostics\Filament\Pages\SpeedAndErrorsPage;
use Capell\Diagnostics\Models\PageVisit;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

use Spatie\Permission\Models\Role;

const GIB = 1024 ** 3;

beforeEach(function (): void {
    Role::findOrCreate('super_admin');
    actingAs(User::factory()->create()->assignRole('super_admin'));
    $this->site = Site::factory()->withTranslations()->create();

    // A server on which everything is as it should be.
    config()->set([
        'app.debug' => false,
        'cache.default' => 'array',
        'capell-html-cache.enabled' => true,
        'capell-html-cache.deploy_warm.enabled' => true,
        'capell.health.disk.minimum_free_bytes' => GIB,
    ]);
});

function healthyServer(
    ?bool $opcache = true,
    float $freeDiskBytes = 50.0 * GIB,
    float $totalDiskBytes = 100.0 * GIB,
    ?bool $queueWorkerStopped = false,
    int $waitingJobs = 0,
    bool $rebuildStopped = false,
): ServerFactsData {
    return new ServerFactsData($opcache, $freeDiskBytes, $totalDiskBytes, $queueWorkerStopped, $waitingJobs, $rebuildStopped);
}

/** A job that has waited in the database for an hour. Its table has a database of its own, so MySQL ends no test transaction. */
function waitingJob(): void
{
    config()->set([
        'database.connections.waiting' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
        'queue.default' => 'database',
        'queue.connections.database' => ['driver' => 'database', 'connection' => 'waiting', 'table' => 'waiting_jobs', 'queue' => 'default'],
    ]);
    DB::purge('waiting');
    Schema::connection('waiting')->create('waiting_jobs', static function (Blueprint $table): void {
        $table->id();
        $table->string('queue');
        $table->unsignedInteger('reserved_at')->nullable();
        $table->unsignedInteger('available_at');
    });
    DB::connection('waiting')->table('waiting_jobs')->insert(['queue' => 'default', 'available_at' => now()->subHour()->timestamp]);
}

/** @return list<string> */
function suggestions(ServerFactsData $server): array
{
    return array_map(static fn (ImprovementData $suggested): string => $suggested->improvement->value, SuggestImprovementsAction::run($server)->improvements);
}

function visitsOfWeight(Site $site, int $weight, int $milliseconds = 300, bool $isStored = false): void
{
    PageVisit::query()->insert(['site_id' => $site->id, 'day' => now()->toDateString(), 'address' => 'https://one.test/page', 'status' => 200, 'milliseconds' => $milliseconds, 'is_stored' => $isStored, 'weight' => $weight]);
}

it('suggests nothing on a server that is as it should be', function (): void {
    visitsOfWeight($this->site, 9000, 3000);

    expect(suggestions(healthyServer()))->toBe([]);
});

it('suggests room on the disk', function (float $free, float $total, bool $expected): void {
    expect(suggestions(healthyServer(freeDiskBytes: $free * GIB, totalDiskBytes: $total * GIB)))->toBe($expected ? ['disk'] : []);
})->with([
    'less than the limit' => [0.5, 2.0, true],
    'under a twentieth' => [4.0, 100.0, true],
    'a small share of a large disk' => [40.0, 1000.0, false],
    'enough' => [6.0, 100.0, false],
]);

it("suggests debug mode off, but not on a developer's own machine", function (): void {
    config()->set('app.debug', true);
    expect(suggestions(healthyServer()))->toBe(['debug']);

    app()->detectEnvironment(static fn (): string => 'local');
    expect(suggestions(healthyServer()))->toBe([]);
});

it('suggests a queue worker only when it is known to have stopped', function (): void {
    expect(suggestions(healthyServer(queueWorkerStopped: true)))->toBe(['queue'])
        ->and(suggestions(healthyServer(queueWorkerStopped: null)))->toBe([]);

    $reason = SuggestImprovementsAction::run(healthyServer(queueWorkerStopped: true, waitingJobs: 7))->improvements[0]->reason();
    $uncounted = SuggestImprovementsAction::run(healthyServer(queueWorkerStopped: true))->improvements[0]->reason();
    expect($reason)->toContain('7 jobs')->and($uncounted)->not->toContain('0');
});

it('suggests stored pages, with the usual time to build a page', function (): void {
    config()->set('capell-html-cache.enabled', false);

    foreach (range(1, 4) as $visit) {
        visitsOfWeight($this->site, 10, 700);
    }

    expect(SuggestImprovementsAction::run(healthyServer())->improvements[0]->reason())->toContain('not known');

    visitsOfWeight($this->site, 10, 700);
    visitsOfWeight($this->site, 90, 20, isStored: true);
    $suggested = SuggestImprovementsAction::run(healthyServer())->improvements;

    expect($suggested)->toHaveCount(1)
        ->and($suggested[0]->improvement)->toBe(Improvement::StoredPages)
        ->and($suggested[0]->reason())->toContain('0.7 seconds');
});

it('suggests OPcache only when it is known to be off', function (): void {
    expect(suggestions(healthyServer(opcache: false)))->toBe(['opcache'])
        ->and(suggestions(healthyServer(opcache: null)))->toBe([]);
});

it('suggests preparing pages when many first builds were slow and nothing prepares them', function (): void {
    config()->set('capell-html-cache.deploy_warm.enabled', false);
    visitsOfWeight($this->site, 9, 3000);
    visitsOfWeight($this->site, 50, 3000, isStored: true);
    expect(suggestions(healthyServer()))->toBe([]);

    visitsOfWeight($this->site, 1, 3000);
    expect(suggestions(healthyServer()))->toBe(['first_builds']);

    config()->set('capell-html-cache.deploy_warm.enabled', true);
    expect(suggestions(healthyServer()))->toBe([])
        ->and(suggestions(healthyServer(rebuildStopped: true)))->toBe(['first_builds']);
});

it('suggests Redis for a busy site with its cache in files or the database', function (string $store, int $visits, bool $expected): void {
    visitsOfWeight($this->site, $visits);
    config()->set('cache.default', $store);

    expect(suggestions(healthyServer()))->toBe($expected ? ['cache'] : []);
})->with([
    'files' => ['file', 5000, true],
    'database' => ['database', 5000, true],
    'a quiet site' => ['file', 4999, false],
    'redis' => ['redis', 5000, false],
]);

it('shows five at most and the most urgent first', function (): void {
    config()->set(['app.debug' => true, 'cache.default' => 'file', 'capell-html-cache.enabled' => false]);
    visitsOfWeight($this->site, 9000);

    expect(suggestions(healthyServer(opcache: false, freeDiskBytes: 0.0, queueWorkerStopped: true)))
        ->toBe(['disk', 'debug', 'queue', 'stored_pages', 'opcache']);
});

it('names what it cannot see and never guesses', function (): void {
    $suggested = SuggestImprovementsAction::run(new ServerFactsData);

    expect($suggested->improvements)->toBe([])->and($suggested->unknown)->toHaveCount(3)
        ->and(SuggestImprovementsAction::run(healthyServer())->unknown)->toBe([]);
});

it("reads a stopped queue worker from Core's own check", function (): void {
    waitingJob();

    expect(resolve(QueueWorkerCheck::class)->check()->evidence['state'])->toBe(QueueWorkerCheck::STATE_STOPPED);

    $facts = ReadServerFactsAction::run();
    expect($facts->queueWorkerStopped)->toBeTrue()->and($facts->waitingJobs)->toBe(1)->and($facts->freeDiskBytes)->toBeGreaterThan(0);
});

it('shows each suggestion with its reason and steps, in both languages', function (string $locale): void {
    app()->setLocale($locale);
    waitingJob();

    livewire(SpeedAndErrorsPage::class)
        ->assertSee(__('capell-diagnostics::improvements.queue.label'))
        ->assertSeeHtml('<code>php artisan queue:restart</code>');

    foreach (Improvement::cases() as $improvement) {
        $suggested = new ImprovementData($improvement);
        expect($improvement->label())->not->toContain('::')
            ->and($improvement->gain())->not->toContain('::')
            ->and($suggested->reason())->not->toContain('::')
            ->and($suggested->steps())->not->toBeEmpty();
    }
})->with(['en', 'de']);
