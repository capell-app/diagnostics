<?php

declare(strict_types=1);

use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\Diagnostics\Actions\CommandPalette\ListCommandPaletteRunsAction;
use Capell\Diagnostics\Contracts\CommandPaletteProvider;
use Capell\Diagnostics\Data\CommandPaletteCommandData;
use Capell\Diagnostics\Data\CommandPaletteRunData;
use Capell\Diagnostics\Enums\CommandPaletteDanger;
use Capell\Diagnostics\Enums\CommandPaletteType;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Filament\Pages\CommandPalettePage;
use Capell\Diagnostics\Models\CommandPaletteRun;
use Capell\Diagnostics\Tests\Fixtures\CommandPalettePageTestProvider;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function (): void {
    Role::findOrCreate(config('capell.roles.super_admin', 'super_admin'));
    Permission::findOrCreate('View:CommandPalettePage');
    Permission::findOrCreate('Execute:CommandPalettePage');
});

it('allows super admins to access the command palette', function (): void {
    $user = $this->createUserWithRole(config('capell.roles.super_admin', 'super_admin'));

    $this->actingAs($user);

    expect(CommandPalettePage::canAccess())->toBeTrue();
});

it('allows users through diagnostics view gates', function (DiagnosticsPermission $permission): void {
    $this->actingAs($this->createUserWithPermission('View:CommandPalettePage'));

    Gate::define($permission->value, fn (): bool => true);

    expect(CommandPalettePage::canAccess())->toBeTrue();
})->with([
    DiagnosticsPermission::ViewCommandPalettePage,
]);

it('allows users through command execution gates', function (): void {
    $this->actingAs($this->createUser());

    Gate::define(DiagnosticsPermission::ExecuteCommandPalettePage->value, fn (): bool => true);

    expect((new CommandPalettePage)->canExecuteCommands())->toBeTrue();
});

it('groups, filters, selects, and clears visible command palette commands', function (): void {
    app()->instance(CommandPalettePageTestProvider::class, new CommandPalettePageTestProvider);
    app()->tag([CommandPalettePageTestProvider::class], 'capell.diagnostics.command-palette-provider');

    $this->actingAs($this->createUser());

    $page = new CommandPalettePage;

    expect(CommandPalettePage::getNavigationLabel())->toBe('Command Palette')
        ->and(CommandPalettePage::getNavigationGroup())->toBe(NavigationGroupEnum::Reports)
        ->and($page->getTitle())->toBe('Command Palette')
        ->and($page->selectedCommand())->toBeNull();

    $page->query = 'cache';

    expect($page->groupedCommands())->toHaveKey('Operations')
        ->and($page->groupedCommands()['Operations'])->toHaveCount(1);

    $page->selectCommand('page.cache-clear');

    expect($page->selectedCommand()?->id)->toBe('page.cache-clear')
        ->and($page->parameters)->toBe(['--force' => false]);

    $page->clearSelection();

    expect($page->selectedCommandId)->toBeNull()
        ->and($page->parameters)->toBe([])
        ->and($page->warningFor(new CommandPaletteCommandData(
            id: 'safe',
            label: 'Safe',
            type: CommandPaletteType::Navigation,
        )))->toBeNull()
        ->and($page->warningFor(new CommandPaletteCommandData(
            id: 'confirm',
            label: 'Confirm',
            type: CommandPaletteType::Navigation,
            danger: CommandPaletteDanger::Confirm,
        )))->toContain('requires confirmation')
        ->and($page->warningFor(new CommandPaletteCommandData(
            id: 'dangerous',
            label: 'Dangerous',
            type: CommandPaletteType::Navigation,
            danger: CommandPaletteDanger::Dangerous,
        )))->toContain('destructive');
});

it('says the tick is missing and runs nothing until the box is ticked', function (): void {
    app()->instance('test.confirmed-command-provider', new class implements CommandPaletteProvider
    {
        public function commandPaletteCommands(): array
        {
            return [
                'test.confirmed' => new CommandPaletteCommandData(
                    id: 'test.confirmed',
                    label: 'Confirmed command',
                    type: CommandPaletteType::Navigation,
                    url: '/admin/diagnostics/system-health',
                    requiresConfirmation: true,
                ),
            ];
        }
    });
    app()->tag(['test.confirmed-command-provider'], 'capell.diagnostics.command-palette-provider');

    $this->actingAs($this->createUserWithPermission(['View:CommandPalettePage', 'Execute:CommandPalettePage']));

    $page = Livewire::test(CommandPalettePage::class)
        ->call('selectCommand', 'test.confirmed')
        ->call('executeSelectedCommand')
        ->assertOk()
        ->assertHasErrors('confirmed')
        ->assertNoRedirect();

    expect(CommandPaletteRun::query()->count())->toBe(0);

    $page->set('confirmed', true)
        ->call('executeSelectedCommand')
        ->assertHasNoErrors()
        ->assertRedirect('/admin/diagnostics/system-health');

    expect(CommandPaletteRun::query()->count())->toBe(1);
});

it('shows the last runs with who started them, how they ended and what they answered', function (): void {
    app()->instance('test.last-runs-provider', new class implements CommandPaletteProvider
    {
        public function commandPaletteCommands(): array
        {
            $command = static fn (string $id, ?string $ability = null, CommandPaletteType $type = CommandPaletteType::Artisan): CommandPaletteCommandData => new CommandPaletteCommandData(id: $id, label: 'Label of ' . $id, type: $type, ability: $ability);

            return [
                'test.open' => $command('test.open'),
                'test.closed' => $command('test.closed', 'test.never-allowed'),
                'test.page' => $command('test.page', type: CommandPaletteType::Navigation),
            ];
        }
    });
    app()->tag(['test.last-runs-provider'], 'capell.diagnostics.command-palette-provider');
    Gate::define('test.never-allowed', static fn (): bool => false);

    $user = $this->createUserWithPermission(['View:CommandPalettePage', 'Execute:CommandPalettePage']);
    $user->forceFill(['name' => 'Ada Example'])->save();
    $this->actingAs($user);

    foreach ([
        ['test.open', 'succeeded', 'Older answer'],
        ['test.open', 'failed', 'Newer answer, kept by an earlier version with password=hunter2'],
        ['test.closed', 'succeeded', 'Answer of a command this person may not use'],
        ['test.page', 'succeeded', null],
    ] as [$id, $status, $output]) {
        CommandPaletteRun::query()->create([
            'user_id' => $user->getKey(), 'command_id' => $id, 'command_label' => $id, 'status' => $status,
            'parameters' => [], 'output' => $output, 'started_at' => now(), 'finished_at' => now(),
        ]);
    }

    Livewire::test(CommandPalettePage::class)
        ->mountAction('last_runs')
        ->assertMountedActionModalSee(['Label of test.open', 'Ada Example', 'Newer answer', 'Older answer'])
        ->assertMountedActionModalSee(__('capell-diagnostics::package.command_palette_run_status.failed'))
        ->assertMountedActionModalDontSee(['hunter2', 'may not use', 'Label of test.page']);

    expect(array_map(static fn (CommandPaletteRunData $run): ?string => $run->answer, ListCommandPaletteRunsAction::run($user)))
        ->toBe(['Newer answer, kept by an earlier version with password=[redacted]', 'Older answer']);
});

it('offers the last runs only to people who may run commands', function (): void {
    $this->actingAs($this->createUserWithPermission('View:CommandPalettePage'));

    Livewire::test(CommandPalettePage::class)->assertActionHidden('last_runs');
});
