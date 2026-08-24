<?php

declare(strict_types=1);

use Capell\Admin\Contracts\Dashboard\ContentHealthDataProvider;
use Capell\Admin\Data\Dashboard\ContentHealthData;
use Capell\Admin\Data\Dashboard\ContentHealthIssueData;
use Capell\Core\Models\Blueprint;
use Capell\Core\Models\Language;
use Capell\Core\Models\Site;
use Capell\Core\Models\Theme;
use Capell\Diagnostics\Actions\EnsureDiagnosticsPermissionsAction;
use Capell\Diagnostics\Actions\Health\RunExtensionHealthChecksAction;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Filament\Widgets\Health\SiteHealthFilamentWidget as SiteHealthWidget;
use Capell\Diagnostics\Tests\Fixtures\Health\FailingFixtureHealthCheck;
use Capell\Tests\Fixtures\Models\User;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Illuminate\Support\Facades\File;

use function Pest\Livewire\livewire;

use Spatie\LaravelData\DataCollection;
use Spatie\Permission\Models\Role;

uses(CreatesAdminUser::class)
    ->group('widget');

beforeEach(function (): void {
    Role::findOrCreate('super_admin');
    app()->instance(ContentHealthDataProvider::class, new class implements ContentHealthDataProvider
    {
        public function build(): ContentHealthData
        {
            return new ContentHealthData(issues: ContentHealthIssueData::collect([], DataCollection::class));
        }
    });
});

function actingAsSiteHealthAdmin(): void
{
    $user = User::factory()->create();
    $user->assignRole('super_admin');
    test()->actingAs($user);
}

it('does not render for a guest', function (): void {
    expect(SiteHealthWidget::canView())->toBeFalse();
});

it('shows a healthy headline once setup and content checks all pass', function (): void {
    actingAsSiteHealthAdmin();
    Site::factory()->create();
    Language::factory()->create();
    Theme::factory()->create();
    Blueprint::factory()->create();

    livewire(SiteHealthWidget::class)
        ->assertOk()
        ->assertSee('Healthy')
        ->assertSee('All checks are healthy.');
});

it('shows a needs-attention headline with a fix link when no site exists', function (): void {
    actingAsSiteHealthAdmin();

    livewire(SiteHealthWidget::class)
        ->assertOk()
        ->assertSee('Needs attention')
        ->assertDontSee('All checks are healthy.');
});

it('shows a needs-attention headline and a system health review link for a broken extender', function (): void {
    actingAsSiteHealthAdmin();
    Site::factory()->create();
    Language::factory()->create();
    Theme::factory()->create();
    Blueprint::factory()->create();

    $packagesPath = sys_get_temp_dir() . '/capell_site_health_widget_' . uniqid();
    File::ensureDirectoryExists($packagesPath . '/fixture-package');
    File::put($packagesPath . '/fixture-package/capell.json', json_encode([
        'name' => 'capell-app/fixture-package',
        'slug' => 'fixture-package',
        'healthChecks' => [
            ['key' => 'fixture.failing', 'label' => 'Failing fixture check', 'class' => FailingFixtureHealthCheck::class, 'severity' => 'critical'],
        ],
    ], JSON_THROW_ON_ERROR));

    app()->instance(RunExtensionHealthChecksAction::class, new RunExtensionHealthChecksAction($packagesPath));

    try {
        livewire(SiteHealthWidget::class)
            ->assertOk()
            ->assertSee('Needs attention')
            ->assertSee('Failing fixture check')
            ->assertSee('View full System Health report');
    } finally {
        File::deleteDirectory($packagesPath);
    }
});

it('omits the system health review link for a user without permission', function (): void {
    test()->actingAs(User::factory()->create());

    livewire(SiteHealthWidget::class)
        ->assertOk()
        ->assertDontSee('View full System Health report');
});

it('shows the system health review link for a user with permission', function (): void {
    EnsureDiagnosticsPermissionsAction::run();

    $user = User::factory()->create();
    $user->givePermissionTo(DiagnosticsPermission::ViewSystemHealthPage->value);
    test()->actingAs($user);

    livewire(SiteHealthWidget::class)
        ->assertOk()
        ->assertSee('View full System Health report');
});
