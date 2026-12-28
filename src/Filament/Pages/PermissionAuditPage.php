<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Filament\Pages;

use BackedEnum;
use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\Core\Enums\Install\InstallMode;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Filament\Pages\Tables\PermissionAuditTable;
use Capell\Diagnostics\Support\DiagnosticsAuthorization;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Override;

class PermissionAuditPage extends Page implements HasActions, HasTable
{
    use InteractsWithActions;
    use InteractsWithTable;

    protected static ?string $slug = 'diagnostics/reports/permission-audit';

    protected static BackedEnum|string|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?int $navigationSort = 3;

    protected string $view = 'capell-admin::components.pages.table';

    #[Override]
    public static function getNavigationLabel(): string
    {
        return (string) __('capell-admin::navigation.permission_audit');
    }

    #[Override]
    public static function canAccess(): bool
    {
        // It audits the role records of Capell's own admin. In an application's own panel those are the application's.
        return ! InstallMode::isEmbedded() && DiagnosticsAuthorization::allows(DiagnosticsPermission::ViewPermissionAuditPage->value);
    }

    #[Override]
    public static function getNavigationGroup(): NavigationGroupEnum
    {
        return NavigationGroupEnum::Reports;
    }

    #[Override]
    public function getTitle(): string
    {
        return __('capell-diagnostics::package.permission_audit');
    }

    public function table(Table $table): Table
    {
        return PermissionAuditTable::configure($table);
    }
}
