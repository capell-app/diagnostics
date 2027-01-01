<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Filament\Pages;

use BackedEnum;
use Capell\Admin\Enums\NavigationGroupEnum;
use Capell\Diagnostics\Actions\CommandPalette\DiscoverCommandPaletteCommandsAction;
use Capell\Diagnostics\Actions\CommandPalette\ExecuteCommandPaletteCommandAction;
use Capell\Diagnostics\Actions\CommandPalette\ListCommandPaletteRunsAction;
use Capell\Diagnostics\Data\CommandPaletteCommandData;
use Capell\Diagnostics\Data\CommandPaletteParameterData;
use Capell\Diagnostics\Enums\CommandPaletteDanger;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Support\DiagnosticsAuthorization;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Override;

final class CommandPalettePage extends Page
{
    public string $query = '';

    public ?string $selectedCommandId = null;

    /**
     * @var array<string, mixed>
     */
    public array $parameters = [];

    public bool $confirmed = false;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCommandLine;

    protected static ?string $slug = 'diagnostics/command-palette';

    protected static ?int $navigationSort = 10;

    protected string $view = 'capell-diagnostics::filament.pages.command-palette';

    #[Override]
    public static function getNavigationLabel(): string
    {
        return (string) __('capell-diagnostics::package.command_palette');
    }

    #[Override]
    public static function getNavigationGroup(): NavigationGroupEnum
    {
        return NavigationGroupEnum::Reports;
    }

    #[Override]
    public static function canAccess(): bool
    {
        return DiagnosticsAuthorization::allows(DiagnosticsPermission::ViewCommandPalettePage->value);
    }

    public function canExecuteCommands(): bool
    {
        return DiagnosticsAuthorization::allows(DiagnosticsPermission::ExecuteCommandPalettePage->value);
    }

    #[Override]
    public function getTitle(): string
    {
        return (string) __('capell-diagnostics::package.command_palette');
    }

    /**
     * @return array<string, array<int, CommandPaletteCommandData>>
     */
    #[Computed]
    public function groupedCommands(): array
    {
        return collect($this->visibleCommands())
            ->filter(fn (CommandPaletteCommandData $command): bool => $this->matchesQuery($command))
            ->groupBy(fn (CommandPaletteCommandData $command): string => $command->group ?? (string) __('capell-diagnostics::package.command_palette_group_commands'))
            ->map(fn (Collection $commands): array => $commands->values()->all())
            ->all();
    }

    #[Computed]
    public function selectedCommand(): ?CommandPaletteCommandData
    {
        if ($this->selectedCommandId === null) {
            return null;
        }

        return collect($this->visibleCommands())
            ->first(fn (CommandPaletteCommandData $command): bool => $command->id === $this->selectedCommandId);
    }

    public function selectCommand(string $commandId): void
    {
        $command = $this->authorizedCommand($commandId);

        $this->selectedCommandId = $command->id;
        $this->confirmed = false;
        $this->resetErrorBag();
        $this->parameters = collect($command->parameters)
            ->mapWithKeys(fn (CommandPaletteParameterData $parameter): array => [$parameter->name => $parameter->default])
            ->all();
    }

    public function clearSelection(): void
    {
        $this->selectedCommandId = null;
        $this->confirmed = false;
        $this->parameters = [];
    }

    public function executeSelectedCommand(): void
    {
        if ($this->selectedCommandId === null) {
            return;
        }

        $this->authorizeCommandExecution();
        $this->resetErrorBag('confirmed');

        // The tick is easy to forget, so say so beside it; the action refuses a run without it in any case.
        if ($this->selectedCommand()?->requiresConfirmation === true && ! $this->confirmed) {
            $this->addError('confirmed', (string) __('capell-diagnostics::package.command_palette_confirmation_missing'));

            return;
        }

        $result = ExecuteCommandPaletteCommandAction::run(
            $this->selectedCommandId,
            [...$this->parameters, '_confirmed' => $this->confirmed],
            auth()->user() ?? throw new AuthorizationException,
        );

        $notification = Notification::make()
            ->title($result->title)
            ->body($result->body);

        if ($result->successful) {
            $notification->success();
        } else {
            $notification->danger();
        }

        $notification->send();

        if ($result->url !== null) {
            $this->redirect($result->url, navigate: true);

            return;
        }

        $this->clearSelection();
    }

    public function warningFor(CommandPaletteCommandData $command): ?string
    {
        return match ($command->danger) {
            CommandPaletteDanger::Safe => null,
            CommandPaletteDanger::Confirm => (string) __('capell-diagnostics::package.command_palette_warning_confirm'),
            CommandPaletteDanger::Dangerous => (string) __('capell-diagnostics::package.command_palette_warning_dangerous'),
        };
    }

    /** @return array<int, Action> */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            Action::make('last_runs')
                ->label(__('capell-diagnostics::package.command_palette_runs'))
                ->icon(Heroicon::OutlinedClock)
                ->color('gray')
                ->visible(fn (): bool => $this->canExecuteCommands())
                ->slideOver()
                ->modalDescription(__('capell-diagnostics::package.command_palette_runs_description'))
                ->modalContent(static function (): View {
                    /** @var view-string $view */
                    $view = 'capell-diagnostics::filament.pages.command-palette-runs';

                    return view($view, ['runs' => ListCommandPaletteRunsAction::run(auth()->user() ?? throw new AuthorizationException)]);
                })
                ->modalSubmitAction(false)
                ->modalCancelActionLabel(__('capell-diagnostics::package.command_palette_runs_close')),
        ];
    }

    private function authorizeCommandExecution(): void
    {
        DiagnosticsAuthorization::authorize(DiagnosticsPermission::ExecuteCommandPalettePage->value);
    }

    /**
     * @return array<string, CommandPaletteCommandData>
     */
    private function visibleCommands(): array
    {
        return array_filter(
            DiscoverCommandPaletteCommandsAction::run(),
            $this->canSeeCommand(...),
        );
    }

    private function canSeeCommand(CommandPaletteCommandData $command): bool
    {
        if ($command->viewAbility === null) {
            return true;
        }

        return DiagnosticsAuthorization::allows($command->viewAbility);
    }

    private function authorizedCommand(string $commandId): CommandPaletteCommandData
    {
        $command = collect($this->visibleCommands())
            ->first(fn (CommandPaletteCommandData $paletteCommand): bool => $paletteCommand->id === $commandId);

        throw_unless($command instanceof CommandPaletteCommandData, AuthorizationException::class);

        return $command;
    }

    private function matchesQuery(CommandPaletteCommandData $command): bool
    {
        if ($this->query === '') {
            return true;
        }

        $query = mb_strtolower($this->query);

        return str_contains(mb_strtolower($command->label), $query)
            || ($command->description !== null && str_contains(mb_strtolower($command->description), $query))
            || collect($command->keywords)->contains(fn (string $keyword): bool => str_contains(mb_strtolower($keyword), $query));
    }
}
