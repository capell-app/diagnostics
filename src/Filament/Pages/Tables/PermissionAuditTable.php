<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Filament\Pages\Tables;

use Capell\Admin\Filament\Contracts\TableConfigurator;
use Capell\Diagnostics\Actions\DashboardReports\BuildPermissionAuditQueryAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Override;

class PermissionAuditTable implements TableConfigurator
{
    #[Override]
    public static function configure(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => BuildPermissionAuditQueryAction::run())
            ->emptyStateHeading(__('capell-diagnostics::package.permission_audit_empty'))
            ->emptyStateDescription(__('capell-diagnostics::package.permission_audit_empty_description'))
            ->columns([
                TextColumn::make('name')
                    ->label(__('capell-diagnostics::package.role'))
                    ->sortable(),
                TextColumn::make('users_count')
                    ->label(__('capell-diagnostics::package.users'))
                    ->sortable(),
                TextColumn::make('permissions_count')
                    ->label(__('capell-diagnostics::package.permissions'))
                    ->sortable(),
            ])
            ->striped()
            ->paginated();
    }
}
