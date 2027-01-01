<?php

declare(strict_types=1);

use Capell\Diagnostics\Actions\CommandPalette\ExecuteCommandPaletteCommandAction;
use Capell\Diagnostics\Actions\DashboardReports\DeletePendingQueueJobAction;
use Capell\Diagnostics\Actions\DashboardReports\PruneQueueMonitorsAction;
use Capell\Diagnostics\Actions\DashboardReports\RetryFailedJobAction;
use Capell\Diagnostics\Actions\DashboardReports\RetrySelectedFailedJobsAction;
use Capell\Diagnostics\Filament\Pages\CommandPalettePage;
use Capell\Diagnostics\Filament\Pages\DiagnosticsPage;
use Capell\Diagnostics\Filament\Pages\PermissionAuditPage;
use Capell\Diagnostics\Filament\Pages\QueueHealthPage;
use Capell\Diagnostics\Filament\Pages\SpeedAndErrorsPage;
use Capell\Diagnostics\Filament\Pages\SystemHealthPage;
use Filament\Pages\Page;
use Illuminate\Auth\Access\AuthorizationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    $role = config('capell.roles.super_admin', 'super_admin');
    Role::findOrCreate(is_string($role) ? $role : 'super_admin');

    foreach ([
        'View:DiagnosticsPage',
        'Execute:DiagnosticsPage',
        'View:PermissionAuditPage',
        'View:CommandPalettePage',
        'Execute:CommandPalettePage',
        'View:SystemHealthPage',
        'View:SpeedAndErrorsPage',
        'View:QueueHealthPage',
        'Execute:QueueHealthPage',
        'Delete:QueueHealthPage',
    ] as $permissionName) {
        Permission::findOrCreate($permissionName);
    }
});

it('matches operational page access to the read permissions', function (string $pageClass, string $permissionName): void {
    if (! is_subclass_of($pageClass, Page::class)) {
        throw new LogicException('Expected a Filament page class.');
    }

    $user = $this->createUserWithPermission($permissionName);
    $this->actingAs($user);

    expect($pageClass::canAccess())->toBeTrue();
})->with([
    'diagnostics' => [DiagnosticsPage::class, 'View:DiagnosticsPage'],
    'command palette' => [CommandPalettePage::class, 'View:CommandPalettePage'],
    'permission audit' => [PermissionAuditPage::class, 'View:PermissionAuditPage'],
    'queue health' => [QueueHealthPage::class, 'View:QueueHealthPage'],
    'speed and errors' => [SpeedAndErrorsPage::class, 'View:SpeedAndErrorsPage'],
    'system health' => [SystemHealthPage::class, 'View:SystemHealthPage'],
]);

it('matches execute permissions to the execution surfaces', function (): void {
    $user = $this->createUserWithPermission('Execute:CommandPalettePage');
    $this->actingAs($user);

    expect((new CommandPalettePage)->canExecuteCommands())->toBeTrue()
        ->and(DiagnosticsPage::userCanRunMakers())->toBeFalse();
});

it('blocks protected diagnostics actions without their execute or destructive permissions', function (string $operation): void {
    $user = $this->createUser();
    $this->actingAs($user);

    expect(fn (): mixed => match ($operation) {
        'command-palette' => ExecuteCommandPaletteCommandAction::run('missing-command', [], $user),
        'retry-failed-job' => RetryFailedJobAction::run('missing-job'),
        'retry-selected-jobs' => RetrySelectedFailedJobsAction::run([]),
        'delete-pending-job' => DeletePendingQueueJobAction::run(1),
        'prune-queue-monitor' => PruneQueueMonitorsAction::run(),
        default => throw new LogicException('Unknown diagnostics operation.'),
    })->toThrow(AuthorizationException::class);
})->with([
    'command palette' => ['command-palette'],
    'retry failed job' => ['retry-failed-job'],
    'retry selected jobs' => ['retry-selected-jobs'],
    'delete pending job' => ['delete-pending-job'],
    'prune queue monitor' => ['prune-queue-monitor'],
]);
