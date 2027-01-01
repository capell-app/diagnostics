<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Filament\Pages\Tables;

use Capell\Admin\Filament\Contracts\TableConfigurator;
use Capell\Admin\Support\Notifications\FailureReason;
use Capell\Core\Data\Database\SqlFragment;
use Capell\Core\Facades\CapellDatabase;
use Capell\Diagnostics\Actions\DashboardReports\BuildQueueHealthQueryAction;
use Capell\Diagnostics\Actions\DashboardReports\DeletePendingQueueJobAction;
use Capell\Diagnostics\Actions\DashboardReports\DiscoverQueueMonitorQueuesAction;
use Capell\Diagnostics\Actions\DashboardReports\ForgetFailedJobsAction;
use Capell\Diagnostics\Actions\DashboardReports\FormatQueueJobNameAction;
use Capell\Diagnostics\Actions\DashboardReports\PruneQueueMonitorsAction;
use Capell\Diagnostics\Actions\DashboardReports\RetryFailedJobAction;
use Capell\Diagnostics\Actions\DashboardReports\RetrySelectedFailedJobsAction;
use Capell\Diagnostics\Actions\DashboardReports\SummarizeFailedJobExceptionAction;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Enums\QueueOperationStatus;
use Capell\Diagnostics\Filament\Pages\QueueHealthPage;
use Capell\Diagnostics\Models\FailedJob;
use Capell\Diagnostics\Models\PendingQueueJob;
use Capell\Diagnostics\Models\QueueMonitor;
use Capell\Diagnostics\Support\DiagnosticsAuthorization;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Override;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class QueueHealthTable implements TableConfigurator
{
    /** The Retry all choice that covers every kind of failed job. */
    private const string RETRY_ALL_KINDS = '*';

    #[Override]
    public static function configure(Table $table, ?QueueHealthPage $page = null): Table
    {
        return $table
            ->query(fn (): Builder => BuildQueueHealthQueryAction::run(self::activeTab($page)))
            ->emptyStateIcon(fn (HasTable $livewire): Heroicon => self::isNarrowed($livewire) ? Heroicon::OutlinedMagnifyingGlass : Heroicon::OutlinedCheckCircle)
            ->emptyStateHeading(fn (HasTable $livewire): string => self::isNarrowed($livewire)
                ? __('capell-diagnostics::package.queue_operations_filtered_empty')
                : __('capell-diagnostics::package.queue_operations_empty'))
            ->emptyStateDescription(fn (HasTable $livewire): string => self::isNarrowed($livewire)
                ? __('capell-diagnostics::package.queue_operations_filtered_empty_description')
                : __('capell-diagnostics::package.queue_operations_empty_description'))
            ->columns([
                TextColumn::make('operation_status')
                    ->label(__('capell-diagnostics::package.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => QueueOperationStatus::tryFrom($state)?->getLabel() ?? $state)
                    ->color(fn (string $state): string => QueueOperationStatus::tryFrom($state)?->color() ?? 'primary'),
                TextColumn::make('operation_name')
                    ->label(__('capell-diagnostics::package.job'))
                    ->formatStateUsing(fn (string $state): string => self::readableJobName($state))
                    ->description(fn (Model $record): string => class_basename(self::jobClass($record)))
                    ->wrap(),
                TextColumn::make('queue')
                    ->label(__('capell-diagnostics::package.queue'))
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('attempts_count')
                    ->label(__('capell-diagnostics::package.attempts'))
                    ->alignEnd()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('duration_seconds')
                    ->label(__('capell-diagnostics::package.duration'))
                    ->formatStateUsing(fn (?int $state): string => $state === null ? '-' : __('capell-diagnostics::package.duration_seconds', ['seconds' => $state]))
                    ->alignEnd()
                    ->visible(fn (): bool => self::activeTab($page) === 'history'),
                TextColumn::make('operation_started_at')
                    ->label(fn (): string => match (self::activeTab($page)) {
                        'pending' => __('capell-diagnostics::package.queue_date_pending'),
                        'failed' => __('capell-diagnostics::package.queue_date_failed'),
                        default => __('capell-diagnostics::package.queue_date_history'),
                    })
                    ->since()
                    ->dateTimeTooltip('j M Y, H:i:s'),
                TextColumn::make('exception_message')
                    ->label(__('capell-diagnostics::package.exception'))
                    ->formatStateUsing(fn (?string $state): string => SummarizeFailedJobExceptionAction::run($state))
                    ->limit(100)
                    ->wrap()
                    ->visible(fn (): bool => self::activeTab($page) === 'failed'),
            ])
            ->groups([
                Group::make('job')
                    ->label(__('capell-diagnostics::package.job'))
                    ->getKeyFromRecordUsing(fn (Model $record): string => self::jobClass($record))
                    ->getTitleFromRecordUsing(fn (Model $record): string => self::readableJobName(self::jobClass($record)))
                    ->getDescriptionFromRecordUsing(fn (Model $record): string => trans_choice(
                        'capell-diagnostics::package.queue_group_count',
                        self::countJobsOfKind($page, self::jobClass($record)),
                    ))
                    ->orderQueryUsing(fn (Builder $query, string $direction): Builder => self::orderByJob($query, $page, $direction))
                    ->scopeQueryByKeyUsing(fn (Builder $query, ?string $key): Builder => self::whereJobIs($query, $page, (string) $key))
                    ->titlePrefixedWithLabel(false)
                    ->collapsible(),
            ])
            // Applied on mount; QueueHealthPage::updatedActiveTab() keeps it right per tab.
            ->defaultGroup(self::activeTab($page) === 'history' ? null : 'job')
            ->filters(self::filters())
            ->headerActions(self::headerActions($page))
            ->recordActions(self::recordActions())
            ->toolbarActions(self::toolbarActions($page))
            ->striped()
            ->paginated();
    }

    /**
     * @return array<int, mixed>
     */
    private static function filters(): array
    {
        return [
            SelectFilter::make('status')
                ->label(__('capell-diagnostics::package.status'))
                ->options(QueueOperationStatus::class)
                ->query(fn (Builder $query, array $data): Builder => self::applyStatusFilter($query, $data['value'] ?? null)),
            SelectFilter::make('queue')
                ->label(__('capell-diagnostics::package.queue'))
                ->options(function (): array {
                    $options = [];

                    foreach (DiscoverQueueMonitorQueuesAction::run() as $queue) {
                        $options[$queue] = $queue;
                    }

                    return $options;
                }),
            Filter::make('date_range')
                ->label(__('capell-diagnostics::package.date_range'))
                ->schema([
                    DatePicker::make('from')
                        ->label(__('capell-diagnostics::package.date_from'))
                        ->helperText(__('capell-diagnostics::helpers.QueueHealthTable.from')),
                    DatePicker::make('until')
                        ->label(__('capell-diagnostics::package.date_until'))
                        ->helperText(__('capell-diagnostics::helpers.QueueHealthTable.until')),
                ])
                ->query(fn (Builder $query, array $data): Builder => self::applyDateFilter($query, $data)),
            Filter::make('job_class')
                ->label(__('capell-diagnostics::package.job_class'))
                ->schema([
                    TextInput::make('name')
                        ->label(__('capell-diagnostics::package.job_class'))
                        ->helperText(__('capell-diagnostics::helpers.QueueHealthTable.name')),
                ])
                ->query(fn (Builder $query, array $data): Builder => self::applyJobClassFilter($query, $data['name'] ?? null)),
        ];
    }

    /**
     * @return array<int, Action>
     */
    private static function headerActions(?QueueHealthPage $page = null): array
    {
        $actions = [self::retryAllAction($page)];

        if (! (bool) config('capell-diagnostics.queue_monitor.prune_enabled', true)) {
            return $actions;
        }

        $actions[] = Action::make('prune_queue_monitors')
            ->label(__('capell-diagnostics::package.prune_queue_monitors'))
            ->icon('heroicon-o-trash')
            ->color('gray')
            ->requiresConfirmation()
            ->visible(fn (): bool => self::canDeleteQueueOperations())
            ->action(function (): void {
                self::authorizeQueueDeletion();

                $pruned = PruneQueueMonitorsAction::run();
                $count = is_numeric($pruned) ? (int) $pruned : 0;

                Notification::make('capell-diagnostics-queue-pruned')
                    ->title(__('capell-diagnostics::package.queue_monitors_pruned', ['count' => $count]))
                    ->success()
                    ->send();
            });

        return $actions;
    }

    /**
     * Retries every failed job, or every failed job of one kind, without selecting them
     * page by page. The kinds match the table's groups.
     */
    private static function retryAllAction(?QueueHealthPage $page): Action
    {
        return Action::make('retry_all_failed_jobs')
            ->label(__('capell-diagnostics::package.retry_all_failed_jobs'))
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->visible(fn (): bool => self::activeTab($page) === 'failed'
                && (bool) config('capell-diagnostics.queue_monitor.retry_enabled', true)
                && self::canExecuteQueueOperations()
                && self::failedJobsQuery()?->exists() === true)
            ->modalHeading(__('capell-diagnostics::package.retry_all_failed_jobs_heading'))
            ->modalDescription(__('capell-diagnostics::package.retry_all_failed_jobs_description'))
            ->modalSubmitActionLabel(__('capell-diagnostics::package.retry_all_failed_jobs_submit'))
            ->schema([
                Select::make('job')
                    ->label(__('capell-diagnostics::package.retry_all_failed_jobs_which'))
                    ->options(fn (): array => self::retryAllOptions())
                    ->default(self::RETRY_ALL_KINDS)
                    ->selectablePlaceholder(false)
                    ->native()
                    ->required(),
            ])
            ->action(function (array $data): void {
                self::authorizeQueueExecution();

                $kinds = self::failedJobUuidsByKind();
                $job = is_string($data['job'] ?? null) ? $data['job'] : self::RETRY_ALL_KINDS;
                $uuids = $job === self::RETRY_ALL_KINDS ? array_merge([], ...array_values($kinds)) : ($kinds[$job] ?? []);
                $retried = 0;

                try {
                    foreach (array_chunk($uuids, 500) as $chunk) {
                        $retried += count(resolve(RetrySelectedFailedJobsAction::class)->handle($chunk));
                    }
                } catch (RuntimeException $runtimeException) {
                    Notification::make('capell-diagnostics-queue-retry-all-failed')
                        ->title(__('capell-diagnostics::package.retry_not_done'))
                        ->body(($retried > 0 ? e(__('capell-diagnostics::package.failed_jobs_retried', ['count' => $retried])) . ' ' : '') . FailureReason::of($runtimeException)->toHtml())
                        ->danger()
                        ->send();

                    return;
                }

                Notification::make('capell-diagnostics-queue-retried-all')
                    ->title(__('capell-diagnostics::package.failed_jobs_retried', ['count' => $retried]))
                    ->success()
                    ->send();
            });
    }

    /**
     * @return array<string, string>
     */
    private static function retryAllOptions(): array
    {
        $kinds = self::failedJobUuidsByKind();
        $total = array_sum(array_map(count(...), $kinds));
        $options = [self::RETRY_ALL_KINDS => trans_choice('capell-diagnostics::package.retry_all_failed_jobs_all', $total, ['count' => $total])];

        foreach ($kinds as $jobClass => $uuids) {
            $options[$jobClass] = __('capell-diagnostics::package.retry_all_failed_jobs_kind', [
                'job' => self::readableJobName($jobClass),
                'count' => count($uuids),
            ]);
        }

        return $options;
    }

    /**
     * Failed job UUIDs keyed by the job name the table groups by, read in id order so
     * a long list is never loaded in one query.
     *
     * @return array<string, list<string>>
     */
    private static function failedJobUuidsByKind(): array
    {
        $kinds = [];

        $query = self::failedJobsQuery();

        if (! $query instanceof Builder) {
            return [];
        }

        foreach ($query->reorder()->select(['id', 'uuid', 'payload'])->lazyById(500) as $failedJob) {
            if ($failedJob instanceof FailedJob && is_string($failedJob->uuid) && $failedJob->uuid !== '') {
                $kinds[self::jobClass($failedJob)][] = $failedJob->uuid;
            }
        }

        ksort($kinds);

        return $kinds;
    }

    /**
     * @return Builder<FailedJob>|null
     */
    private static function failedJobsQuery(): ?Builder
    {
        $query = resolve(BuildQueueHealthQueryAction::class)->handle('failed');

        if (! $query->getModel() instanceof FailedJob) {
            return null;
        }

        /** @var Builder<FailedJob> $query */
        return $query;
    }

    /**
     * @return array<int, Action>
     */
    private static function recordActions(): array
    {
        return [
            Action::make('details')
                ->label(__('capell-diagnostics::package.details'))
                ->icon('heroicon-o-information-circle')
                ->modalSubmitAction(false)
                ->modalHeading(fn (Model $record): string => (string) $record->getAttribute('operation_name'))
                ->modalDescription(fn (Model $record): string => SummarizeFailedJobExceptionAction::run($record->getAttribute('exception_message'))),
            Action::make('retry')
                ->label(__('capell-diagnostics::package.retry'))
                ->icon('heroicon-o-arrow-path')
                ->color('warning')
                ->requiresConfirmation()
                ->visible(fn (Model $record): bool => $record instanceof FailedJob
                    && self::canExecuteQueueOperations()
                    && (bool) config('capell-diagnostics.queue_monitor.retry_enabled', true))
                ->action(function (Model $record): void {
                    self::authorizeQueueExecution();

                    try {
                        RetryFailedJobAction::run($record);
                    } catch (RuntimeException $runtimeException) {
                        Notification::make('capell-diagnostics-queue-retry-failed')
                            ->title(__('capell-diagnostics::package.retry_not_done'))
                            ->body(FailureReason::of($runtimeException)->toHtml())
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make('capell-diagnostics-queue-retried')
                        ->title(__('capell-diagnostics::package.failed_job_retried'))
                        ->success()
                        ->send();
                }),
            Action::make('forget_failed')
                ->label(__('capell-diagnostics::package.forget_failed_job'))
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription(__('capell-diagnostics::package.forget_failed_job_description'))
                ->visible(fn (Model $record): bool => $record instanceof FailedJob && self::canDeleteQueueOperations())
                ->action(function (Model $record): void {
                    self::authorizeQueueDeletion();

                    if ($record instanceof FailedJob) {
                        self::forgetFailedJobs(collect([$record]));
                    }
                }),
            Action::make('delete_pending')
                ->label(__('capell-diagnostics::package.delete_pending_job'))
                ->disabled(fn (Model $record): bool => $record instanceof PendingQueueJob && $record->reserved_at !== null)
                ->tooltip(fn (Model $record): ?string => $record instanceof PendingQueueJob && $record->reserved_at !== null
                    ? (string) __('capell-diagnostics::package.pending_job_removal_refused')
                    : null)
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription(__('capell-diagnostics::package.pending_job_removal_description'))
                ->visible(fn (Model $record): bool => $record instanceof PendingQueueJob
                    && self::canDeleteQueueOperations()
                    && (bool) config('capell-diagnostics.queue_monitor.delete_pending_enabled', true))
                ->action(function (Model $record): void {
                    self::authorizeQueueDeletion();

                    if (! $record instanceof PendingQueueJob) {
                        return;
                    }

                    try {
                        DeletePendingQueueJobAction::run($record);
                    } catch (RuntimeException $runtimeException) {
                        Notification::make('capell-diagnostics-pending-job-removal-refused')
                            ->title(__('capell-diagnostics::package.removal_not_done'))
                            ->body(FailureReason::of($runtimeException)->toHtml())
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make('capell-diagnostics-pending-job-deleted')
                        ->title(__('capell-diagnostics::package.pending_job_deleted'))
                        ->success()
                        ->send();
                }),
        ];
    }

    /**
     * @return array<int, BulkAction>
     */
    private static function toolbarActions(?QueueHealthPage $page = null): array
    {
        return [
            BulkAction::make('retry_failed_jobs')
                ->label(__('capell-diagnostics::package.retry_selected_failed_jobs'))
                ->icon('heroicon-o-arrow-path')
                ->color('warning')
                ->requiresConfirmation()
                ->visible(fn (): bool => self::activeTab($page) === 'failed'
                    && (bool) config('capell-diagnostics.queue_monitor.retry_enabled', true)
                    && self::canExecuteQueueOperations())
                ->action(function (EloquentCollection $records): void {
                    self::authorizeQueueExecution();

                    $failedJobs = $records->filter(fn (Model $record): bool => $record instanceof FailedJob);

                    try {
                        $retried = RetrySelectedFailedJobsAction::run($failedJobs);
                    } catch (RuntimeException $runtimeException) {
                        Notification::make('capell-diagnostics-queue-bulk-retry-failed')
                            ->title(__('capell-diagnostics::package.retry_not_done'))
                            ->body(FailureReason::of($runtimeException)->toHtml())
                            ->danger()
                            ->send();

                        return;
                    }

                    Notification::make('capell-diagnostics-queue-bulk-retried')
                        ->title(__('capell-diagnostics::package.failed_jobs_retried', ['count' => count($retried)]))
                        ->success()
                        ->send();
                })
                ->deselectRecordsAfterCompletion(),
            BulkAction::make('forget_failed_jobs')
                ->label(__('capell-diagnostics::package.forget_failed_job'))
                ->icon('heroicon-o-trash')
                ->color('danger')
                ->requiresConfirmation()
                ->modalDescription(__('capell-diagnostics::package.forget_failed_jobs_description'))
                ->visible(fn (): bool => self::activeTab($page) === 'failed'
                    && self::canDeleteQueueOperations())
                ->action(function (EloquentCollection $records): void {
                    self::authorizeQueueDeletion();
                    self::forgetFailedJobs($records->whereInstanceOf(FailedJob::class)->toBase());
                })
                ->deselectRecordsAfterCompletion(),
        ];
    }

    /** @param Collection<int, FailedJob> $failedJobs */
    private static function forgetFailedJobs(Collection $failedJobs): void
    {
        $removed = ForgetFailedJobsAction::run($failedJobs);

        Notification::make('capell-diagnostics-failed-jobs-forgotten')
            ->title(trans_choice('capell-diagnostics::package.failed_jobs_forgotten', $removed, ['count' => $removed]))
            ->success()
            ->send();
    }

    private static function jobClass(Model $record): string
    {
        $name = $record->getAttribute('operation_name');

        return is_string($name) ? $name : '';
    }

    private static function readableJobName(string $jobClass): string
    {
        return resolve(FormatQueueJobNameAction::class)->handle($jobClass);
    }

    /**
     * Whether a search or a filter value is narrowing the list, so an empty list is not good news.
     */
    private static function isNarrowed(HasTable $livewire): bool
    {
        if ($livewire->hasTableSearch()) {
            return true;
        }

        foreach (array_keys($livewire->getTable()->getFilters()) as $filterName) {
            foreach ($livewire->getTableFilterState($filterName) ?? [] as $value) {
                if ($value !== false && filled($value)) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function activeTab(?QueueHealthPage $page): string
    {
        return $page->activeTab ?? 'history';
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private static function orderByJob(Builder $query, ?QueueHealthPage $page, string $direction): Builder
    {
        $direction = $direction === 'desc' ? 'desc' : 'asc';

        // The base query sorts newest first; that must come after the job, or one job splits into several groups.
        $query->reorder();

        if (self::activeTab($page) === 'history') {
            return $query->orderBy('name', $direction)->latest('started_at');
        }

        $payload = SqlFragment::raw($query->getQuery()->getGrammar()->wrap('payload'));
        $jobName = CapellDatabase::for($query->getModel())->queryDialect()->jsonExtract($payload, '$.displayName');

        $query->getQuery()->orderBy($jobName->expression(), $direction)->addBinding($jobName->bindings, 'order');

        return $query->latest(self::activeTab($page) === 'failed' ? 'failed_at' : 'created_at');
    }

    private static function countJobsOfKind(?QueueHealthPage $page, string $jobClass): int
    {
        /** @var Builder<Model> $query */
        $query = resolve(BuildQueueHealthQueryAction::class)->handle(self::activeTab($page));

        return self::whereJobIs($query, $page, $jobClass)->count();
    }

    /**
     * Queue payloads are stored as text, so match the JSON-encoded displayName
     * exactly with LIKE. An explicit ESCAPE character keeps backslashes literal
     * on every database, because each one treats backslashes in LIKE differently.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private static function whereJobIs(Builder $query, ?QueueHealthPage $page, string $jobClass): Builder
    {
        if (self::activeTab($page) === 'history') {
            return $query->where('name', $jobClass);
        }

        $encoded = json_encode(['displayName' => $jobClass], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        $pattern = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_substr($encoded, 1, -1)) . '%';

        return $query->whereRaw("payload like ? escape '!'", [$pattern]);
    }

    private static function canExecuteQueueOperations(): bool
    {
        return DiagnosticsAuthorization::allows(DiagnosticsPermission::ExecuteQueueHealthPage->value);
    }

    private static function canDeleteQueueOperations(): bool
    {
        return DiagnosticsAuthorization::allows(DiagnosticsPermission::DeleteQueueHealthPage->value);
    }

    private static function authorizeQueueExecution(): void
    {
        throw_unless(self::canExecuteQueueOperations(), HttpException::class, 403);
    }

    private static function authorizeQueueDeletion(): void
    {
        throw_unless(self::canDeleteQueueOperations(), HttpException::class, 403);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private static function applyStatusFilter(Builder $query, mixed $status): Builder
    {
        if (! is_string($status) || $status === '') {
            return $query;
        }

        $model = $query->getModel();

        if ($model instanceof QueueMonitor) {
            return match ($status) {
                QueueOperationStatus::Succeeded->value => $query->whereNotNull('finished_at')->where('failed', false),
                QueueOperationStatus::Failed->value => $query->whereNotNull('finished_at')->where('failed', true),
                QueueOperationStatus::Running->value => $query->whereNull('finished_at'),
                default => $query->whereRaw('1 = 0'),
            };
        }

        if ($model instanceof FailedJob) {
            return $status === QueueOperationStatus::Failed->value ? $query : $query->whereRaw('1 = 0');
        }

        if ($model instanceof PendingQueueJob) {
            return match ($status) {
                QueueOperationStatus::Processing->value => $query->whereNotNull('reserved_at'),
                QueueOperationStatus::Delayed->value => $query->whereNull('reserved_at')->where('available_at', '>', now()->timestamp),
                QueueOperationStatus::Pending->value => $query->whereNull('reserved_at')->where('available_at', '<=', now()->timestamp),
                default => $query->whereRaw('1 = 0'),
            };
        }

        return $query;
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, mixed>  $data
     * @return Builder<TModel>
     */
    private static function applyDateFilter(Builder $query, array $data): Builder
    {
        if ($query->getModel() instanceof PendingQueueJob) {
            return self::applyPendingJobDateFilter($query, $data);
        }

        $column = match (true) {
            $query->getModel() instanceof FailedJob => 'failed_at',
            default => 'started_at',
        };

        return $query
            ->when(
                $data['from'] ?? null,
                fn (Builder $query, string $date): Builder => $query->whereDate($column, '>=', $date),
            )
            ->when(
                $data['until'] ?? null,
                fn (Builder $query, string $date): Builder => $query->whereDate($column, '<=', $date),
            );
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, mixed>  $data
     * @return Builder<TModel>
     */
    private static function applyPendingJobDateFilter(Builder $query, array $data): Builder
    {
        $from = $data['from'] ?? null;
        $until = $data['until'] ?? null;

        if (is_string($from) && $from !== '') {
            $query->where('created_at', '>=', Date::parse($from)->startOfDay()->timestamp);
        }

        if (is_string($until) && $until !== '') {
            $query->where('created_at', '<=', Date::parse($until)->endOfDay()->timestamp);
        }

        return $query;
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private static function applyJobClassFilter(Builder $query, mixed $name): Builder
    {
        if (! is_string($name) || $name === '') {
            return $query;
        }

        $model = $query->getModel();
        $needle = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $name) . '%';

        if ($model instanceof QueueMonitor) {
            return $query->where('name', 'like', $needle);
        }

        if ($model instanceof FailedJob || $model instanceof PendingQueueJob) {
            return $query->where('payload', 'like', $needle);
        }

        return $query;
    }
}
