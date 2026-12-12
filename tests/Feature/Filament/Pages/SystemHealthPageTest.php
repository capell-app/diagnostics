<?php

declare(strict_types=1);

use Capell\Admin\Actions\SyncDashboardFilamentWidgetSettingsAction;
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
