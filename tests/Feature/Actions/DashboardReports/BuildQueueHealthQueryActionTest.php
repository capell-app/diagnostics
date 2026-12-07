<?php

declare(strict_types=1);

namespace Capell\Admin\Tests\Feature\Actions\DashboardReports;

use Capell\Diagnostics\Actions\DashboardReports\BuildQueueHealthQueryAction;
use Capell\Diagnostics\Enums\QueueOperationStatus;
use Capell\Diagnostics\Filament\Pages\Tables\QueueHealthTable;
use Capell\Diagnostics\Models\FailedJob;
use Capell\Diagnostics\Models\PendingQueueJob;
use Capell\Diagnostics\Models\QueueMonitor;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Mockery;
use RuntimeException;

beforeEach(function (): void {
    $failedSchema = Schema::connection((new FailedJob)->getConnectionName());
    if (! $failedSchema->hasTable('failed_jobs')) {
        $failedSchema->create('failed_jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at');
        });
    }
    $pendingSchema = Schema::connection((new PendingQueueJob)->getConnectionName());
    if (! $pendingSchema->hasTable('jobs')) {
        $pendingSchema->create('jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('queue');
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
    }
});

it('returns failed jobs with the most recent failure first', function (): void {
    $older = FailedJob::query()->create([
        'uuid' => 'older', 'connection' => 'database', 'queue' => 'default',
        'payload' => '{}', 'exception' => 'Failed', 'failed_at' => '2026-06-01 00:00:00',
    ]);
    $newer = FailedJob::query()->create([
        'uuid' => 'newer', 'connection' => 'database', 'queue' => 'default',
        'payload' => '{}', 'exception' => 'Failed', 'failed_at' => '2026-06-02 00:00:00',
    ]);

    expect(resolve(BuildQueueHealthQueryAction::class)->handle('failed')->pluck('id')->all())->toBe([$newer->getKey(), $older->getKey()]);
});

it('builds queue health table columns filters and row operations', function (): void {
    $table = QueueHealthTable::configure(queueHealthTableForCoverage());

    expect(array_keys($table->getColumns()))->toContain(
        'operation_status',
        'operation_name',
        'queue',
        'attempts_count',
        'duration_seconds',
        'operation_started_at',
        'exception_message',
    )->and(array_keys($table->getColumns()))->not->toContain('progress', 'operation_finished_at')
        ->and(array_keys($table->getGroups()))->toBe(['job'])
        ->and(array_keys($table->getFilters()))->toContain('status', 'queue', 'date_range', 'job_class')
        ->and(collect($table->getRecordActions())
            ->filter(fn (mixed $action): bool => $action instanceof Action)
            ->map(fn (Action $action): ?string => $action->getName())
            ->all())->toContain('details', 'retry', 'delete_pending');
});

it('labels queue operation statuses from an enum', function (): void {
    expect(QueueOperationStatus::Succeeded->getLabel())->toBe(__('capell-diagnostics::package.queue_operations_status_succeeded'))
        ->and(QueueOperationStatus::Failed->color())->toBe('danger')
        ->and(QueueOperationStatus::Running->color())->toBe('warning')
        ->and(QueueOperationStatus::Delayed->color())->toBe('gray');
});

it('filters failed, running and delayed operations by their persisted status', function (): void {
    $table = QueueHealthTable::configure(queueHealthTableForCoverage());
    $filter = $table->getFilter('status');
    throw_unless($filter instanceof SelectFilter, RuntimeException::class);
    $failed = FailedJob::query()->create([
        'uuid' => 'failure', 'connection' => 'database', 'queue' => 'default',
        'payload' => '{}', 'exception' => 'Failed', 'failed_at' => now(),
    ]);
    $running = QueueMonitor::query()->create(['job_id' => 'running', 'started_at' => now()]);
    QueueMonitor::query()->create(['job_id' => 'finished', 'started_at' => now(), 'finished_at' => now()]);
    $delayed = PendingQueueJob::query()->create([
        'queue' => 'default', 'payload' => [], 'attempts' => 0,
        'reserved_at' => null, 'available_at' => now()->addHour()->timestamp, 'created_at' => now()->timestamp,
    ]);
    PendingQueueJob::query()->create([
        'queue' => 'default', 'payload' => [], 'attempts' => 0,
        'reserved_at' => null, 'available_at' => now()->subHour()->timestamp, 'created_at' => now()->timestamp,
    ]);
    PendingQueueJob::query()->create([
        'queue' => 'default', 'payload' => [], 'attempts' => 1,
        'reserved_at' => now()->timestamp, 'available_at' => now()->addHour()->timestamp, 'created_at' => now()->timestamp,
    ]);

    expect($filter->apply(FailedJob::query(), ['value' => 'failed'])->pluck('id')->all())->toBe([$failed->getKey()])
        ->and($filter->apply(FailedJob::query(), ['value' => 'running'])->count())->toBe(0)
        ->and($filter->apply(QueueMonitor::query(), ['value' => 'running'])->pluck('id')->all())->toBe([$running->getKey()])
        ->and($filter->apply(PendingQueueJob::query(), ['value' => 'delayed'])->pluck('id')->all())->toBe([$delayed->getKey()]);
});

it('includes both date boundaries when filtering pending jobs', function (): void {
    $filter = QueueHealthTable::configure(queueHealthTableForCoverage())->getFilter('date_range');
    throw_unless($filter instanceof Filter, RuntimeException::class);
    $included = [];
    foreach (['2026-05-31 23:59:59', '2026-06-01 00:00:00', '2026-06-02 23:59:59', '2026-06-03 00:00:00'] as $index => $date) {
        $job = PendingQueueJob::query()->create([
            'queue' => 'default', 'payload' => [], 'attempts' => 0,
            'reserved_at' => null, 'available_at' => now()->timestamp,
            'created_at' => CarbonImmutable::parse($date)->timestamp,
        ]);
        if (in_array($index, [1, 2], true)) {
            $included[] = $job->getKey();
        }
    }

    expect($filter->apply(PendingQueueJob::query(), ['from' => '2026-06-01', 'until' => '2026-06-02'])->pluck('id')->all())->toBe($included);
});

it('finds job classes in monitor names and pending payloads', function (): void {
    $filter = QueueHealthTable::configure(queueHealthTableForCoverage())->getFilter('job_class');
    throw_unless($filter instanceof Filter, RuntimeException::class);
    $monitor = QueueMonitor::query()->create(['job_id' => 'import', 'name' => 'ImportJob', 'started_at' => now()]);
    QueueMonitor::query()->create(['job_id' => 'mail', 'name' => 'SendMailJob', 'started_at' => now()]);
    $import = PendingQueueJob::query()->create([
        'queue' => 'default', 'payload' => ['displayName' => 'ImportJob'], 'attempts' => 0,
        'reserved_at' => null, 'available_at' => now()->timestamp, 'created_at' => now()->timestamp,
    ]);
    PendingQueueJob::query()->create([
        'queue' => 'default', 'payload' => ['displayName' => 'SendMailJob'], 'attempts' => 0,
        'reserved_at' => null, 'available_at' => now()->timestamp, 'created_at' => now()->timestamp,
    ]);

    expect($filter->apply(QueueMonitor::query(), ['name' => 'ImportJob'])->pluck('id')->all())->toBe([$monitor->getKey()])
        ->and($filter->apply(PendingQueueJob::query(), ['name' => 'ImportJob'])->pluck('id')->all())->toBe([$import->getKey()]);
});

function queueHealthTableForCoverage(): Table
{
    $livewire = Mockery::mock(HasTable::class);
    $livewire->shouldIgnoreMissing();
    $livewire->shouldReceive('makeFilamentTranslatableContentDriver')->andReturn(null)->byDefault();
    $livewire->shouldReceive('getTableFilterState')->andReturn([])->byDefault();
    $livewire->shouldReceive('isTableLoaded')->andReturnTrue()->byDefault();
    $livewire->shouldReceive('getTableArguments')->andReturn([])->byDefault();

    return Table::make($livewire);
}
