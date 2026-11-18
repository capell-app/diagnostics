<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Filament\Pages;

use BackedEnum;
use Capell\Admin\Contracts\Diagnostics\SiteHealthSubpage;
use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\Admin\Filament\Pages\SiteHealthPage;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Filament\Pages\Tables\QueueHealthTable;
use Capell\Diagnostics\Filament\Widgets\QueueOperationsStatsFilamentWidget;
use Capell\Diagnostics\Models\FailedJob;
use Capell\Diagnostics\Models\PendingQueueJob;
use Capell\Diagnostics\Support\DiagnosticsAuthorization;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Pages\Page;
use Filament\Resources\Concerns\HasTabs;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use Override;

class QueueHealthPage extends Page implements HasActions, HasTable, SiteHealthSubpage
{
    use HasTabs;
    use InteractsWithActions;
    use InteractsWithTable;

    protected static bool $shouldRegisterNavigation = true;

    protected static ?string $slug = 'diagnostics/reports/queue-health';

    protected static BackedEnum|string|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?int $navigationSort = 2;

    #[Override]
    public static function getNavigationLabel(): string
    {
        return (string) __('capell-admin::navigation.queue_health');
    }

    #[Override]
    public static function canAccess(): bool
    {
        return DiagnosticsAuthorization::allows(DiagnosticsPermission::ViewQueueHealthPage->value);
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
    public function getTitle(): string
    {
        return __('capell-diagnostics::package.queue_health');
    }

    public function mount(): void
    {
        $this->loadDefaultActiveTab();
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $tabs = [
            'history' => Tab::make(__('capell-diagnostics::package.queue_operations_tab_history')),
        ];

        $failedJob = new FailedJob;

        if (SchemaFacade::connection($failedJob->getConnectionName())->hasTable($failedJob->getTable())) {
            $tabs['failed'] = Tab::make(__('capell-diagnostics::package.queue_operations_tab_failed'));
        }

        if ($this->shouldShowPendingJobsTab()) {
            $tabs['pending'] = Tab::make(__('capell-diagnostics::package.queue_operations_tab_pending'));
        }

        return $tabs;
    }

    #[Override]
    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getTabsContentComponent(),
                EmbeddedTable::make(),
            ]);
    }

    public function table(Table $table): Table
    {
        return QueueHealthTable::configure($table, $this);
    }

    public function shouldShowPendingJobsTab(): bool
    {
        $pendingJob = new PendingQueueJob;

        return config('queue.default') === 'database'
            && (bool) config('capell-diagnostics.queue_monitor.pending_jobs_enabled', true)
            && SchemaFacade::connection($pendingJob->getConnectionName())->hasTable($pendingJob->getTable());
    }

    /**
     * @return array<int, class-string>
     */
    #[Override]
    protected function getHeaderWidgets(): array
    {
        return [
            QueueOperationsStatsFilamentWidget::class,
        ];
    }
}
