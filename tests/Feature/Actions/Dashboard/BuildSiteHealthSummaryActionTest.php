<?php

declare(strict_types=1);

use Capell\Admin\Contracts\Dashboard\ContentHealthDataProvider;
use Capell\Admin\Data\Dashboard\ContentHealthData;
use Capell\Admin\Data\Dashboard\ContentHealthIssueData;
use Capell\Core\Models\Blueprint;
use Capell\Core\Models\Language;
use Capell\Core\Models\Site;
use Capell\Core\Models\Theme;
use Capell\Diagnostics\Actions\Dashboard\BuildSiteHealthSummaryAction;
use Capell\Diagnostics\Actions\EnsureDiagnosticsPermissionsAction;
use Capell\Diagnostics\Actions\Health\RunExtensionHealthChecksAction;
use Capell\Diagnostics\Data\Dashboard\SiteHealthOutcomeData;
use Capell\Diagnostics\Data\Dashboard\SiteHealthSummaryData;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Enums\HealthOutcomeStatus;
use Capell\Diagnostics\Enums\SiteHealthHeadline;
use Capell\Diagnostics\Filament\Widgets\Health\SiteHealthFilamentWidget;
use Capell\Diagnostics\Models\DiagnosticsHealthSnapshot;
use Capell\Diagnostics\Tests\Fixtures\Health\FailingFixtureHealthCheck;
use Capell\Diagnostics\Tests\Fixtures\Health\PassingFixtureHealthCheck;
use Capell\Diagnostics\Tests\Fixtures\Health\StubFixtureHealthCheck;
use Capell\Diagnostics\Tests\Fixtures\Health\ThrowingFixtureHealthCheck;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Spatie\LaravelData\DataCollection;

/**
 * Completes basic setup (site, language, theme, blueprint) so the setup and
 * content checks the summary also folds in start from a healthy baseline —
 * each scenario then perturbs only the dimension it is testing.
 */
function completeSiteHealthSetup(): void
{
    Site::factory()->create();
    Language::factory()->create();
    Theme::factory()->create();
    Blueprint::factory()->create();
    EnsureDiagnosticsPermissionsAction::run();
}

/**
 * Binds a ContentHealthDataProvider that reports the given issue count so
 * content-check scenarios do not depend on a real content package.
 */
function bindContentHealthIssueCount(int $count): void
{
    app()->instance(ContentHealthDataProvider::class, new readonly class($count) implements ContentHealthDataProvider
    {
        public function __construct(private int $count) {}

        public function build(): ContentHealthData
        {
            return new ContentHealthData(
                issues: ContentHealthIssueData::collect([
                    new ContentHealthIssueData(
                        id: 'fixture-issue',
                        label: 'Fixture content issue',
                        count: $this->count,
                        filterUrl: $this->count > 0 ? '/admin/fixture-content' : null,
                    ),
                ], DataCollection::class),
            );
        }
    });
}

/**
 * Declares one manifest health check for a temporary fixture package and
 * binds RunExtensionHealthChecksAction to discover only it, mirroring the
 * pattern used by RunExtensionHealthChecksActionTest.
 *
 * @param  array{key: string, label: string, class: string, severity: string}  $healthCheck
 */
function declareFixtureHealthCheckForSummary(array $healthCheck): string
{
    $packagesPath = sys_get_temp_dir() . '/capell_site_health_summary_' . uniqid();
    $packagePath = $packagesPath . '/fixture-package';
    File::ensureDirectoryExists($packagePath);

    File::put($packagePath . '/capell.json', json_encode([
        'name' => 'capell-app/fixture-package',
        'slug' => 'fixture-package',
        'healthChecks' => [$healthCheck],
    ], JSON_THROW_ON_ERROR));

    app()->instance(RunExtensionHealthChecksAction::class, new RunExtensionHealthChecksAction($packagesPath, $packagesPath . '/missing-installed.json'));

    return $packagesPath;
}

/**
 * @return list<HealthOutcomeStatus>
 */
function outcomeStatuses(SiteHealthSummaryData $summary): array
{
    return [
        ...$summary->issues->toCollection()->map(fn (SiteHealthOutcomeData $outcome): HealthOutcomeStatus => $outcome->status)->all(),
        ...$summary->healthy->toCollection()->map(fn (SiteHealthOutcomeData $outcome): HealthOutcomeStatus => $outcome->status)->all(),
    ];
}

/**
 * Finds one outcome by id in a summary outcome collection, throwing rather
 * than returning null so callers get a real object to assert against.
 *
 * @param  DataCollection<int, SiteHealthOutcomeData>  $outcomes
 */
function requireSiteHealthOutcome(DataCollection $outcomes, string $id): SiteHealthOutcomeData
{
    $outcome = $outcomes->toCollection()->firstWhere('id', $id);

    if (! $outcome instanceof SiteHealthOutcomeData) {
        throw new RuntimeException(sprintf('Expected a site-health outcome [%s] to exist.', $id));
    }

    return $outcome;
}

beforeEach(function (): void {
    bindContentHealthIssueCount(0);
});

it('reports a healthy headline when every check passes', function (): void {
    completeSiteHealthSetup();

    $summary = BuildSiteHealthSummaryAction::run();

    expect($summary->headline)->toBe(SiteHealthHeadline::Healthy)
        ->and($summary->issues->count())->toBe(0)
        ->and($summary->healthy->count())->toBeGreaterThan(0);
});

it('reports a review headline when a content check needs attention', function (): void {
    completeSiteHealthSetup();
    bindContentHealthIssueCount(3);

    $summary = BuildSiteHealthSummaryAction::run();

    $issue = requireSiteHealthOutcome($summary->issues, 'content.fixture-issue');

    expect($summary->headline)->toBe(SiteHealthHeadline::Review)
        ->and($issue->status)->toBe(HealthOutcomeStatus::Warning)
        ->and($issue->reason)->toContain('3')
        ->and($issue->actionUrl)->toBe('/admin/fixture-content')
        ->and($issue->actionLabel)->not->toBeNull();
});

it('reports a needs-attention headline when a critical extension check fails', function (): void {
    completeSiteHealthSetup();
    $path = declareFixtureHealthCheckForSummary([
        'key' => 'fixture.failing',
        'label' => 'Failing fixture check',
        'class' => FailingFixtureHealthCheck::class,
        'severity' => 'critical',
    ]);

    try {
        $summary = BuildSiteHealthSummaryAction::run();

        $issue = requireSiteHealthOutcome($summary->issues, 'extension.capell-app/fixture-package.fixture.failing');

        expect($summary->headline)->toBe(SiteHealthHeadline::NeedsAttention)
            ->and($issue->status)->toBe(HealthOutcomeStatus::Failing);
    } finally {
        File::deleteDirectory($path);
    }
});

it('reports a review headline (not needs-attention) when a non-critical extension check fails', function (): void {
    completeSiteHealthSetup();
    $path = declareFixtureHealthCheckForSummary([
        'key' => 'fixture.failing',
        'label' => 'Failing fixture check',
        'class' => FailingFixtureHealthCheck::class,
        'severity' => 'warning',
    ]);

    try {
        $summary = BuildSiteHealthSummaryAction::run();
        $issue = requireSiteHealthOutcome($summary->issues, 'extension.capell-app/fixture-package.fixture.failing');

        expect($summary->headline)->toBe(SiteHealthHeadline::Review)
            ->and($issue->status)->toBe(HealthOutcomeStatus::Warning);
    } finally {
        File::deleteDirectory($path);
    }
});

it('classifies a stub extension check as unknown and reviews rather than hiding it', function (): void {
    completeSiteHealthSetup();
    $path = declareFixtureHealthCheckForSummary([
        'key' => 'fixture.stub',
        'label' => 'Stub fixture check',
        'class' => StubFixtureHealthCheck::class,
        'severity' => 'warning',
    ]);

    try {
        $summary = BuildSiteHealthSummaryAction::run();
        $issue = requireSiteHealthOutcome($summary->issues, 'extension.capell-app/fixture-package.fixture.stub');

        expect($summary->headline)->toBe(SiteHealthHeadline::Review)
            ->and($issue->status)->toBe(HealthOutcomeStatus::Unknown);
    } finally {
        File::deleteDirectory($path);
    }
});

it('classifies a broken extension check declaration as unavailable and needs attention', function (): void {
    completeSiteHealthSetup();
    $path = declareFixtureHealthCheckForSummary([
        'key' => 'fixture.broken',
        'label' => 'Broken fixture check',
        'class' => 'Capell\\Diagnostics\\Does\\Not\\Exist',
        'severity' => 'critical',
    ]);

    try {
        $summary = BuildSiteHealthSummaryAction::run();
        $issue = requireSiteHealthOutcome($summary->issues, 'extension.capell-app/fixture-package.fixture.broken');

        expect($summary->headline)->toBe(SiteHealthHeadline::NeedsAttention)
            ->and($issue->status)->toBe(HealthOutcomeStatus::Unavailable);
    } finally {
        File::deleteDirectory($path);
    }
});

it('never calls the site healthy when the extension checks could not run at all', function (): void {
    Exceptions::fake();
    completeSiteHealthSetup();

    // A folder where Composer's list should be: it exists and cannot be read as a file.
    app()->instance(RunExtensionHealthChecksAction::class, new RunExtensionHealthChecksAction(
        customInstalledJsonPath: sys_get_temp_dir(),
    ));

    $summary = BuildSiteHealthSummaryAction::run();

    expect($summary->headline)->toBe(SiteHealthHeadline::NeedsAttention)
        ->and(requireSiteHealthOutcome($summary->issues, 'extension.checks')->status)->toBe(HealthOutcomeStatus::Unavailable);
    Exceptions::assertReportedCount(1);
});

it('reports needs-attention when no site exists yet, with a fix destination', function (): void {
    Language::factory()->create();
    Theme::factory()->create();
    Blueprint::factory()->create();

    $summary = BuildSiteHealthSummaryAction::run();

    $issue = requireSiteHealthOutcome($summary->issues, 'setup.site');

    expect($summary->headline)->toBe(SiteHealthHeadline::NeedsAttention)
        ->and($issue->status)->toBe(HealthOutcomeStatus::Failing)
        ->and($issue->actionUrl)->not->toBeNull()
        ->and($issue->actionLabel)->not->toBeNull();
});

it('surfaces a registered extender by package name without importing its class', function (): void {
    completeSiteHealthSetup();
    $path = declareFixtureHealthCheckForSummary([
        'key' => 'fixture.tagged',
        'label' => 'Tagged extender check',
        'class' => PassingFixtureHealthCheck::class,
        'severity' => 'warning',
    ]);

    try {
        $summary = BuildSiteHealthSummaryAction::run();

        $tagged = requireSiteHealthOutcome($summary->healthy, 'extension.capell-app/fixture-package.fixture.tagged');

        expect($tagged->label)->toBe('Tagged extender check');
    } finally {
        File::deleteDirectory($path);
    }
});

it('never reports a healthy headline while any included outcome is not healthy', function (): void {
    completeSiteHealthSetup();
    bindContentHealthIssueCount(1);

    $summary = BuildSiteHealthSummaryAction::run();
    $statuses = outcomeStatuses($summary);

    $allHealthy = collect($statuses)->every(fn (HealthOutcomeStatus $status): bool => $status->isHealthy());

    expect($summary->headline === SiteHealthHeadline::Healthy)->toBe($allHealthy)
        ->and($allHealthy)->toBeFalse();
});

it('never reports a non-healthy headline while every included outcome is healthy', function (): void {
    completeSiteHealthSetup();

    $summary = BuildSiteHealthSummaryAction::run();
    $statuses = outcomeStatuses($summary);

    $allHealthy = collect($statuses)->every(fn (HealthOutcomeStatus $status): bool => $status->isHealthy());

    expect($allHealthy)->toBeTrue()
        ->and($summary->headline)->toBe(SiteHealthHeadline::Healthy);
});

it('ranks issues as failing, warning, unknown, then unavailable, ahead of healthy detail', function (): void {
    completeSiteHealthSetup();
    bindContentHealthIssueCount(2);

    $packagesPath = sys_get_temp_dir() . '/capell_site_health_summary_rank_' . uniqid();
    File::ensureDirectoryExists($packagesPath . '/fixture-package');
    File::put($packagesPath . '/fixture-package/capell.json', json_encode([
        'name' => 'capell-app/fixture-package',
        'slug' => 'fixture-package',
        'healthChecks' => [
            ['key' => 'fixture.stub', 'label' => 'Stub', 'class' => StubFixtureHealthCheck::class, 'severity' => 'warning'],
            ['key' => 'fixture.broken', 'label' => 'Broken', 'class' => 'Missing\\Class', 'severity' => 'critical'],
            ['key' => 'fixture.failing', 'label' => 'Failing', 'class' => FailingFixtureHealthCheck::class, 'severity' => 'critical'],
        ],
    ], JSON_THROW_ON_ERROR));

    app()->instance(RunExtensionHealthChecksAction::class, new RunExtensionHealthChecksAction($packagesPath, $packagesPath . '/missing-installed.json'));

    try {
        $summary = BuildSiteHealthSummaryAction::run();
        $ranks = $summary->issues->toCollection()->map(fn (SiteHealthOutcomeData $outcome): int => $outcome->status->rank())->all();
        $sorted = $ranks;
        sort($sorted);

        expect($ranks)->toBe($sorted)
            ->and($ranks[0])->toBe(HealthOutcomeStatus::Failing->rank());
    } finally {
        File::deleteDirectory($packagesPath);
    }
});

it('never runs a command or records a snapshot while building the summary', function (): void {
    completeSiteHealthSetup();

    expect(DiagnosticsHealthSnapshot::query()->count())->toBe(0);

    BuildSiteHealthSummaryAction::run();

    expect(DiagnosticsHealthSnapshot::query()->count())->toBe(0);
});

it('omits the system health link for a user without permission', function (): void {
    completeSiteHealthSetup();
    $this->actingAs($this->createUser());

    $summary = BuildSiteHealthSummaryAction::run();

    expect($summary->systemHealthUrl)->toBeNull();
});

it('includes the system health link for a user with permission', function (): void {
    completeSiteHealthSetup();
    $this->actingAs($this->createUserWithPermission(DiagnosticsPermission::ViewSystemHealthPage->value));

    $summary = BuildSiteHealthSummaryAction::run();

    expect($summary->systemHealthUrl)->toEndWith('/admin/diagnostics/system-health');
});

it('keeps database queries bounded while building the summary', function (): void {
    completeSiteHealthSetup();

    DB::enableQueryLog();
    BuildSiteHealthSummaryAction::run();
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect(count($queries))->toBeLessThanOrEqual(10);
});

it('renders a failed health check without exception paths or secrets', function (): void {
    $this->withoutExceptionHandling();
    $this->actingAsAdmin();
    Exceptions::fake();
    completeSiteHealthSetup();
    $path = declareFixtureHealthCheckForSummary([
        'key' => 'fixture.throws',
        'label' => 'Throwing health check',
        'class' => ThrowingFixtureHealthCheck::class,
        'severity' => 'critical',
    ]);

    try {
        Livewire::withoutLazyLoading()->test(SiteHealthFilamentWidget::class)
            ->assertSee('Throwing health check')
            ->assertDontSee('/private/capell/credentials.php')
            ->assertDontSee('test-private-token');
        Exceptions::assertReported(fn (RuntimeException $exception): bool => str_contains($exception->getMessage(), 'test-private-token'));
    } finally {
        File::deleteDirectory($path);
    }
});
