# Command Palette

Diagnostics can expose safe operational shortcuts through command palette providers. Providers return command metadata; execution and authorisation stay in the Diagnostics package.

## Register a Provider

Implement `CommandPaletteProvider` and tag it as `capell.diagnostics.command-palette-provider`. Each returned key should be stable because command runs are persisted.

```php
use Capell\Diagnostics\Contracts\CommandPaletteProvider;
use Capell\Diagnostics\Data\CommandPaletteCommandData;
use Capell\Diagnostics\Enums\CommandPaletteDanger;
use Capell\Diagnostics\Enums\CommandPaletteType;

final class DemoPaletteProvider implements CommandPaletteProvider
{
    public function commandPaletteCommands(): array
    {
        return [
            'demo.clear-cache' => new CommandPaletteCommandData(
                id: 'demo.clear-cache',
                label: __('host-app::diagnostics.clear_demo_cache'),
                type: CommandPaletteType::Artisan,
                description: __('host-app::diagnostics.clear_demo_cache_description'),
                command: 'cache:clear',
                ability: 'run_diagnostics_commands',
                danger: CommandPaletteDanger::Safe,
                requiresConfirmation: true,
                keywords: ['cache', 'demo'],
                group: 'Demo',
            ),
        ];
    }
}

$this->app->singleton(DemoPaletteProvider::class);
$this->app->tag([DemoPaletteProvider::class], 'capell.diagnostics.command-palette-provider');
```

Use host-package translations for labels and descriptions. Do not put user-facing text directly in provider classes.

## Command Data

| Field                  | Use                                                                                                             |
| ---------------------- | --------------------------------------------------------------------------------------------------------------- |
| `id`                   | Stable command identifier.                                                                                      |
| `type`                 | Command type, such as link or Artisan command.                                                                  |
| `command`              | Command string for command-backed entries.                                                                      |
| `ability`              | Authorisation ability checked before execution. The built-in Artisan commands use `Execute:CommandPalettePage`. |
| `danger`               | Risk level shown in the UI.                                                                                     |
| `requiresConfirmation` | Adds a confirmation step before execution.                                                                      |
| `parameters`           | Parameter definitions for command input.                                                                        |
| `keywords`             | Search terms for palette filtering.                                                                             |

Keep dangerous commands out unless they have explicit authorisation and confirmation.

## Dynamic Capell Artisan Commands

`CapellArtisanPaletteCommandProvider` offers only the commands in its own list, each with a `safe` or `confirm` level and the parameters it may take. Any other `capell:*` command stays out of the palette, and so does a new option of a listed command, until somebody adds it to that list.

This keeps a newly introduced destructive command out of the admin.

## Output Redaction

Command palette execution output is redacted before it is returned to the admin UI or persisted to `command_palette_runs.output`. The redaction layer covers common secret formats: named passwords, tokens and keys in lines, sentences, tables, arrays, JSON and command options, `Authorization` headers, passwords and tokens in URLs, private keys, and tokens known by their form. **Last runs** in the header of the page shows the newest runs and redacts each answer again, and the errors on **Background jobs** pass through the same layer.

Providers should still avoid exposing commands that print secrets or broad environment dumps. Redaction is a backstop, not a reason to make sensitive commands widely available.
