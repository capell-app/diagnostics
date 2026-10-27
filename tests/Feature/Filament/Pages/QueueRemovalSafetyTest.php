<?php

declare(strict_types=1);

use Capell\Diagnostics\Filament\Pages\QueueHealthPage;
use Capell\Diagnostics\Models\PendingQueueJob;
use Filament\Notifications\Notification;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    config(['queue.default' => 'database', 'capell-diagnostics.queue_monitor.queues' => ['default']]);
    $role = config('capell.roles.super_admin', 'super_admin');
    throw_unless(is_string($role), RuntimeException::class);
    Role::findOrCreate($role);
    $this->actingAs($this->createUserWithRole($role));

    Schema::dropIfExists('jobs');
    Schema::create('jobs', function (Blueprint $table): void {
        $table->id();
        $table->string('queue');
        $table->longText('payload');
        $table->unsignedTinyInteger('attempts');
        $table->unsignedInteger('reserved_at')->nullable();
        $table->unsignedInteger('available_at');
        $table->unsignedInteger('created_at');
    });
});

function queueRemovalSafetyJob(?int $reservedAt = null): PendingQueueJob
{
    $id = DB::table('jobs')->insertGetId([
        'queue' => 'default',
        'payload' => '{}',
        'attempts' => 0,
        'reserved_at' => $reservedAt,
        'available_at' => now()->timestamp,
        'created_at' => now()->timestamp,
    ]);

    return PendingQueueJob::query()->findOrFail($id);
}

it('disables removal of visibly reserved jobs and explains the execution boundary', function (): void {
    $reserved = queueRemovalSafetyJob(now()->getTimestamp());
    $pending = queueRemovalSafetyJob();

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'pending')
        ->assertTableActionDisabled('delete_pending', record: (string) $reserved->id)
        ->assertTableActionEnabled('delete_pending', record: (string) $pending->id)
        ->mountTableAction('delete_pending', record: (string) $pending->id)
        ->assertMountedActionModalSee(__('capell-diagnostics::package.pending_job_removal_description'));
});

it('reports queue removal without claiming that execution was cancelled', function (): void {
    $job = queueRemovalSafetyJob();

    Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'pending')
        ->callTableAction('delete_pending', record: (string) $job->id)
        ->assertNotified(Notification::make('capell-diagnostics-pending-job-deleted')
            ->title(__('capell-diagnostics::package.pending_job_deleted'))
            ->success());

    expect($job->fresh())->toBeNull();
});

it('reports refusal when a worker wins the reservation race from the confirmation modal', function (): void {
    $job = queueRemovalSafetyJob();
    $component = Livewire::test(QueueHealthPage::class)
        ->set('activeTab', 'pending')
        ->mountTableAction('delete_pending', record: (string) $job->id);

    $reserved = false;
    $job->getConnection()->beforeExecuting(function (string $sql) use ($job, &$reserved): void {
        if (! $reserved && str_starts_with(strtolower($sql), 'delete')) {
            $reserved = true;
            $job->getConnection()->table($job->getTable())->where('id', $job->getKey())
                ->update(['reserved_at' => now()->timestamp]);
        }
    });

    $component->callMountedTableAction()
        ->assertNotified(Notification::make('capell-diagnostics-pending-job-removal-refused')
            ->title(__('capell-diagnostics::package.pending_job_removal_refused'))
            ->danger());

    expect($reserved)->toBeTrue()
        ->and($job->fresh()?->reserved_at)->not->toBeNull();
});
