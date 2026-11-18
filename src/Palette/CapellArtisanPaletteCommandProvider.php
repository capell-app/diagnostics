<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Palette;

use Capell\Diagnostics\Contracts\CommandPaletteProvider;
use Capell\Diagnostics\Data\CommandPaletteCommandData;
use Capell\Diagnostics\Data\CommandPaletteParameterData;
use Capell\Diagnostics\Enums\CommandPaletteDanger;
use Capell\Diagnostics\Enums\CommandPaletteParameterType;
use Capell\Diagnostics\Enums\CommandPaletteType;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputOption;

final class CapellArtisanPaletteCommandProvider implements CommandPaletteProvider
{
    /**
     * Only commands explicitly declared here may cross the console-to-web boundary.
     * Parameters are independently allow-listed to prevent future console options
     * from silently becoming web controls.
     *
     * @var array<string, array{danger: CommandPaletteDanger, background: bool, parameters: list<string>}>
     */
    private const array ALLOWED_COMMANDS = [
        'capell:diagnostics:health' => [
            'danger' => CommandPaletteDanger::Safe,
            'background' => true,
            'parameters' => ['--json', '--csv', '--strict'],
        ],
        'capell:html-cache:diagnose' => [
            'danger' => CommandPaletteDanger::Safe,
            'background' => false,
            'parameters' => ['url', '--site', '--json'],
        ],
        'capell:html-cache:clear' => [
            'danger' => CommandPaletteDanger::Confirm,
            'background' => true,
            'parameters' => ['slug', '--recursive'],
        ],
        'capell:html-cache:process-stale' => [
            'danger' => CommandPaletteDanger::Confirm,
            'background' => true,
            'parameters' => ['--limit'],
        ],
    ];

    /**
     * @return array<string, CommandPaletteCommandData>
     */
    public function commandPaletteCommands(): array
    {
        $commands = [];

        $registeredCommands = Artisan::all();

        foreach (self::ALLOWED_COMMANDS as $name => $definition) {
            $consoleCommand = $registeredCommands[$name] ?? null;

            if (! $consoleCommand instanceof Command) {
                continue;
            }

            $danger = $definition['danger'];
            $command = new CommandPaletteCommandData(
                id: 'artisan.' . $name,
                label: Str::headline(str_replace(['capell:', '-'], ['', ' '], $name)),
                type: CommandPaletteType::Artisan,
                description: $consoleCommand->getDescription() !== '' ? $consoleCommand->getDescription() : null,
                command: $name,
                ability: DiagnosticsPermission::ExecuteCommandPalettePage->value,
                viewAbility: DiagnosticsPermission::ViewCommandPalettePage->value,
                danger: $danger,
                requiresConfirmation: $danger !== CommandPaletteDanger::Safe,
                parameters: $this->parametersForCommand($consoleCommand, $definition['parameters']),
                keywords: [$name],
                group: (string) __('capell-diagnostics::package.command_palette_group_developer_tools'),
                sort: 80,
                runInBackground: $definition['background'],
            );

            $commands[$command->id] = $command;
        }

        return $commands;
    }

    /**
     * @param  list<string>  $allowedParameters
     * @return array<int, CommandPaletteParameterData>
     */
    private function parametersForCommand(Command $command, array $allowedParameters): array
    {
        $parameters = [];
        $definition = $command->getDefinition();

        foreach ($definition->getArguments() as $argument) {
            if (! in_array($argument->getName(), $allowedParameters, true)) {
                continue;
            }

            $parameters[] = new CommandPaletteParameterData(
                name: $argument->getName(),
                label: Str::headline($argument->getName()),
                type: CommandPaletteParameterType::String,
                required: $argument->isRequired(),
                description: $argument->getDescription() !== '' ? $argument->getDescription() : null,
                default: $argument->getDefault(),
            );
        }

        foreach ($definition->getOptions() as $option) {
            if (! in_array('--' . $option->getName(), $allowedParameters, true)) {
                continue;
            }

            $parameters[] = new CommandPaletteParameterData(
                name: '--' . $option->getName(),
                label: Str::headline($option->getName()),
                type: $option->acceptValue() ? CommandPaletteParameterType::String : CommandPaletteParameterType::Boolean,
                required: $option->isValueRequired(),
                description: $option->getDescription() !== '' ? $option->getDescription() : null,
                default: $this->defaultForOption($option),
            );
        }

        return $parameters;
    }

    private function defaultForOption(InputOption $option): mixed
    {
        if (! $option->acceptValue()) {
            return false;
        }

        return $option->getDefault();
    }
}
