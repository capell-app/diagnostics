<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Filament\Pages;

use BackedEnum;
use Capell\Admin\Contracts\Diagnostics\SiteHealthSubpage;
use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\Admin\Filament\Pages\SiteHealthPage;
use Capell\Diagnostics\Actions\DashboardReports\BuildQueueHealthQueryAction;
use Capell\Diagnostics\Actions\DashboardReports\DiscoverQueueMonitorQueuesAction;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Filament\Pages\Tables\QueueHealthTable;
use Capell\Diagnostics\Models\FailedJob;
use Capell\Diagnostics\Models\PendingQueueJob;
use Capell\Diagnostics\Models\QueueMonitor;
use Capell\Diagnostics\Support\DiagnosticsAuthorization;
use Carbon\CarbonInterface;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Pages\Page;
use Filament\Resources\Concerns\HasTabs;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use Livewire\Attributes\Url;
use Override;

class QueueHealthPage extends Page implements HasActions, HasTable, SiteHealthSubpage
{
    use HasTabs {
        updatedActiveTab as protected updatedActiveTabFromHasTabs;
    }
    use InteractsWithActions;
    use InteractsWithTable;

    /** Bound to ?tab= so a link, such as the dashboard's Failed jobs card, can open one tab. */
    #[Url(as: 'tab')]
    public ?string $activeTab = null;

    protected static bool $shouldRegisterNavigation = true;

    protected static ?string $slug = 'diagnostics/reports/queue-health';

    protected static BackedEnum|string|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?int $navigationSort = 2;

    private ?CarbonInterface $oldestStuckJobAvailableAt = null;

    private bool $oldestStuckJobResolved = false;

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
        $this->forgetUnknownTab();
        $this->loadDefaultActiveTab();
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $tabs = [];

        if ($this->shouldShowPendingJobsTab()) {
            $tabs['pending'] = Tab::make(__('capell-diagnostics::package.queue_operations_tab_pending'))
                ->badge(fn (): int => app(BuildQueueHealthQueryAction::class)->handle('pending')->count());
        }

        $failedJob = new FailedJob;

        if (SchemaFacade::connection($failedJob->getConnectionName())->hasTable($failedJob->getTable())) {
            $tabs['failed'] = Tab::make(__('capell-diagnostics::package.queue_operations_tab_failed'))
                ->badge(fn (): ?int => app(BuildQueueHealthQueryAction::class)->handle('failed')->count() ?: null)
                ->badgeColor('danger');
        }

        $tabs['history'] = Tab::make(__('capell-diagnostics::package.queue_operations_tab_history'));

        return $tabs;
    }

    #[Override]
    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                Callout::make(__('capell-diagnostics::package.queue_worker_stopped_heading'))
                    ->description(fn (): string => __('capell-diagnostics::package.queue_worker_stopped_description', [
                        'age' => $this->oldestStuckJobAvailableAt()?->diffForHumans(),
                    ]))
                    ->danger()
                    ->visible(fn (): bool => $this->oldestStuckJobAvailableAt() instanceof CarbonInterface),
                $this->getTabsContentComponent(),
                EmbeddedTable::make(),
            ]);
    }

    public function table(Table $table): Table
    {
        return QueueHealthTable::configure($table, $this);
    }

    /**
     * Filament only applies the default grouping on mount, so set it for each tab:
     * Waiting and Failed group by job, History lists runs newest first.
     */
    public function updatedActiveTab(): void
    {
        $this->updatedActiveTabFromHasTabs();

        $this->tableGrouping = $this->activeTab === 'history' ? null : 'job:asc';
    }

    public function shouldShowPendingJobsTab(): bool
    {
        $pendingJob = new PendingQueueJob;

        return config('queue.default') === 'database'
            && (bool) config('capell-diagnostics.queue_monitor.pending_jobs_enabled', true)
            && SchemaFacade::connection($pendingJob->getConnectionName())->hasTable($pendingJob->getTable());
    }

    /** A ?tab= value that is not one of this page's tabs falls back to the default tab. */
    private function forgetUnknownTab(): void
    {
        if (filled($this->activeTab) && ! array_key_exists($this->activeTab, $this->getTabs())) {
            $this->activeTab = null;
        }
    }

    /**
     * A live reservation, or a job the queue monitor saw start or finish within the
     * reservation window, means a worker is running. Between two quick jobs nothing is
     * reserved, so the monitor's record is what keeps a busy backlog from looking stuck.
     *
     * @param  array<int, string>  $queues
     */
    private function workerRecentlyActive(array $queues, int $reservationSeconds): bool
    {
        $since = now()->subSeconds($reservationSeconds);

        $hasLiveReservation = PendingQueueJob::query()
            ->forConfiguredQueues($queues)
            ->where('reserved_at', '>=', $since->getTimestamp())
            ->exists();

        if ($hasLiveReservation) {
            return true;
        }

        $monitor = new QueueMonitor;

        if (! SchemaFacade::connection($monitor->getConnectionName())->hasTable($monitor->getTable())) {
            return false;
        }

        return QueueMonitor::query()
            ->when($queues !== [], fn (Builder $query): Builder => $query->whereIn('queue', $queues))
            ->where(fn (Builder $query): Builder => $query
                ->where('started_at', '>=', $since)
                ->orWhere('finished_at', '>=', $since))
            ->exists();
    }

    /**
     * When the oldest job no worker has picked up became due, if that was longer
     * ago than the stale threshold. Reserved jobs are being run, and a worker with a live reservation is busy, not stopped.
     */
    private function oldestStuckJobAvailableAt(): ?CarbonInterface
    {
        if ($this->oldestStuckJobResolved) {
            return $this->oldestStuckJobAvailableAt;
        }

        $this->oldestStuckJobResolved = true;

        if (! $this->shouldShowPendingJobsTab()) {
            return null;
        }

        $configured = config('capell-diagnostics.queue_monitor.stale_pending_seconds', 300);
        $staleAfterSeconds = max(1, is_numeric($configured) ? (int) $configured : 300);

        $queues = app(DiscoverQueueMonitorQueuesAction::class)->handle();
        $retryAfter = config('queue.connections.database.retry_after', 90);
        $reservationSeconds = max(1, is_numeric($retryAfter) ? (int) $retryAfter : 90);

        if ($this->workerRecentlyActive($queues, $reservationSeconds)) {
            return null;
        }

        // Unreserved jobs past due, and jobs whose reservation expired because their worker died.
        $oldest = PendingQueueJob::query()
            ->forConfiguredQueues($queues)
            ->where('available_at', '<=', now()->subSeconds($staleAfterSeconds)->getTimestamp())
            ->where(fn (Builder $query): Builder => $query
                ->whereNull('reserved_at')
                ->orWhere('reserved_at', '<', now()->subSeconds($reservationSeconds)->getTimestamp()))
            ->min('available_at');

        return $this->oldestStuckJobAvailableAt = is_numeric($oldest) ? Date::createFromTimestamp((int) $oldest) : null;
    }
}
