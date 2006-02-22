<?php

declare(strict_types=1);

use Capell\Diagnostics\Filament\Widgets\QueueOperationsStatsFilamentWidget as QueueOperationsStatsWidget;
use Capell\Diagnostics\Models\PendingQueueJob;
use Capell\Diagnostics\Models\QueueMonitor;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

use function Pest\Livewire\livewire;

use Spatie\Permission\Models\Role;

uses()->group('widget');

beforeEach(function (): void {
    $role = config('capell.roles.super_admin', 'super_admin');
    $role = is_string($role) ? $role : 'super_admin';
    Role::findOrCreate($role);

    QueueMonitor::query()->delete();

    $this->actingAs($this->createUserWithRole($role));
});

it('renders known pending job counts as formatted numbers', function (): void {
    QueueMonitor::query()->create([
        'job_id' => 'job-1',
        'name' => 'ImportSiteJob',
        'queue' => 'imports',
        'started_at' => now()->subMinutes(5),
        'finished_at' => now()->subMinutes(3),
        'failed' => false,
        'attempt' => 1,
        'progress' => 100,
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    livewire(QueueOperationsStatsWidget::class)
        ->assertOk()
        ->assertSee(__('capell-diagnostics::package.queue_operations_total_jobs'))
        ->assertDontSee(__('capell-diagnostics::package.queue_operations_unknown'));
});

it('renders the unknown pending label instead of a raw array when the queue driver errors', function (): void {
    config(['capell-diagnostics.queue_monitor.queues' => ['default']]);

    Schema::connection((new PendingQueueJob)->getConnectionName())->dropIfExists('jobs');

    Queue::shouldReceive('size')
        ->with('default')
        ->andThrow(new RuntimeException('queue driver unavailable'));

    livewire(QueueOperationsStatsWidget::class)
        ->assertOk()
        ->assertSee(__('capell-diagnostics::package.queue_operations_unknown'))
        ->assertSee('default: Queue connection error: queue driver unavailable');
});
