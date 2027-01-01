<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Filament\Pages;

use BackedEnum;
use Capell\Admin\Contracts\Diagnostics\SiteHealthSubpage;
use Capell\Admin\Contracts\Diagnostics\SystemHealthScreen;
use Capell\Admin\Enums\DashboardEnum;
use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\Admin\Facades\CapellAdmin;
use Capell\Admin\Filament\Pages\SiteHealthPage;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Support\DiagnosticsAuthorization;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmptyState;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;
use Override;

final class SystemHealthPage extends Dashboard implements SiteHealthSubpage, SystemHealthScreen
{
    protected static bool $shouldRegisterNavigation = true;

    protected static ?string $slug = 'diagnostics/system-health';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHeart;

    #[Override]
    public static function getNavigationLabel(): string
    {
        return (string) __('capell-admin::navigation.system_health');
    }

    #[Override]
    public static function getNavigationParentItem(): ?string
    {
        return SiteHealthPage::canAccess() ? SiteHealthPage::getNavigationLabel() : null;
    }

    #[Override]
    public static function getNavigationGroup(): NavigationGroupEnum
    {
        // Site Health children must share its group to nest beneath it.
        return SiteHealthPage::getNavigationGroup();
    }

    #[Override]
    public static function getRoutePath(Panel $panel): string
    {
        return '/' . self::getSlug($panel);
    }

    #[Override]
    public static function canAccess(): bool
    {
        if (config('capell.dashboard.system_health_enabled', true) === false) {
            return false;
        }

        return DiagnosticsAuthorization::allows(DiagnosticsPermission::ViewSystemHealthPage->value);
    }

    #[Override]
    public function getTitle(): string
    {
        return __('capell-diagnostics::package.system_health');
    }

    /**
     * @return array<class-string<Widget>|WidgetConfiguration>
     */
    #[Override]
    public function getWidgets(): array
    {
        /** @var array<class-string<Widget>|WidgetConfiguration> $widgets */
        $widgets = CapellAdmin::getDashboardFilamentWidgets(DashboardEnum::SystemHealth);

        return $widgets;
    }

    /** Someone who may open the page and see none of its parts reads why, as Site health says when it has nothing to list. */
    #[Override]
    public function getWidgetsContentComponent(): Component
    {
        if ($this->getVisibleWidgets() !== []) {
            return parent::getWidgetsContentComponent();
        }

        return EmptyState::make(__('capell-diagnostics::package.system_health_nothing_visible'))
            ->description(__('capell-diagnostics::package.system_health_nothing_visible_description'))
            ->icon(Heroicon::OutlinedLockClosed);
    }

    #[Override]
    public function getColumns(): array
    {
        return ['default' => 1, 'md' => 3];
    }
}
