<?php

declare(strict_types=1);

use Capell\Admin\Actions\SyncDashboardFilamentWidgetSettingsAction;
use Capell\Core\Models\Language;
use Capell\Core\Models\Site;
use Capell\Core\Models\Theme;
use Capell\Core\Support\Creator\BlueprintCreator;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Filament\Pages\SystemHealthPage;
use Capell\Diagnostics\Filament\Widgets\Health\CacheHealthFilamentWidget;
use Capell\Diagnostics\Filament\Widgets\Health\ConfigDriftFilamentWidget;
use Capell\Diagnostics\Filament\Widgets\Health\ContentGraphHealthFilamentWidget;
use Capell\Diagnostics\Filament\Widgets\Health\ContentHealthFilamentWidget;
use Capell\Diagnostics\Filament\Widgets\Health\MigrationsHealthFilamentWidget;
use Capell\Diagnostics\Filament\Widgets\Health\PackagesInstalledFilamentWidget;
use Capell\Diagnostics\Filament\Widgets\Health\RegistryHealthFilamentWidget;
use Capell\Diagnostics\Filament\Widgets\Health\TailwindBuildStatusFilamentWidget;
use Capell\Tests\Support\Concerns\CreatesAdminUser;

use function Pest\Laravel\get;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(CreatesAdminUser::class);

beforeEach(function (): void {
    Role::findOrCreate('super_admin');
});

it('shows the system health widgets after the dashboard settings sync has run', function (): void {
    // Install and setup run this sync. It switches off every widget key that is not on the main
    // dashboard's default list, and no settings form can switch the System health ones back on.
    SyncDashboardFilamentWidgetSettingsAction::run(forceEnableDefaults: true);

    $this->actingAs($this->createUserWithRole('super_admin'));

    get(SystemHealthPage::getUrl())
        ->assertOk()
        ->assertSeeLivewire(ContentHealthFilamentWidget::class)
        ->assertSeeLivewire(ContentGraphHealthFilamentWidget::class)
        ->assertSeeLivewire(RegistryHealthFilamentWidget::class)
        ->assertSeeLivewire(MigrationsHealthFilamentWidget::class)
        ->assertSeeLivewire(PackagesInstalledFilamentWidget::class)
        ->assertSeeLivewire(ConfigDriftFilamentWidget::class)
        ->assertSeeLivewire(CacheHealthFilamentWidget::class)
        ->assertSeeLivewire(TailwindBuildStatusFilamentWidget::class);
});

it('says so when no part of the page is for this person', function (): void {
    Permission::findOrCreate(DiagnosticsPermission::ViewSystemHealthPage->value);

    // A healthy site, so neither the setup panel nor the setup alerts have anything to say.
    $blueprints = resolve(BlueprintCreator::class);
    $blueprints->createPageTypes();
    $blueprints->createThemeType();
    $blueprints->createSiteType();
    Site::factory()->createOne();
    Theme::query()->update(['default' => true]);
    Language::query()->update(['default' => true]);

    // A role of the site's own: it opens the admin and this page, and none of the panels is for it.
    Role::findOrCreate('panel_user');
    $user = $this->createUserWithPermission(DiagnosticsPermission::ViewSystemHealthPage->value);
    $user->assignRole('panel_user');
    $this->actingAs($user);

    get(SystemHealthPage::getUrl())
        ->assertOk()
        ->assertSee(__('capell-diagnostics::package.system_health_nothing_visible'))
        ->assertSee(__('capell-diagnostics::package.system_health_nothing_visible_description'));

    $this->actingAs($this->createUserWithRole('super_admin'));

    get(SystemHealthPage::getUrl())
        ->assertOk()
        ->assertDontSee(__('capell-diagnostics::package.system_health_nothing_visible'));
});
