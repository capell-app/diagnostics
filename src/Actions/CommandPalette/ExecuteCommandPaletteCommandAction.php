<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\CommandPalette;

use Capell\Admin\Support\Permissions\CapellAbility;
use Capell\Diagnostics\Data\CommandPaletteCommandData;
use Capell\Diagnostics\Data\CommandPaletteResultData;
use Capell\Diagnostics\Enums\CommandPaletteType;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Jobs\RunCommandPaletteArtisanJob;
use Capell\Diagnostics\Models\CommandPaletteRun;
use Capell\Diagnostics\Support\DiagnosticsAuthorization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use RuntimeException;
use Throwable;

final class ExecuteCommandPaletteCommandAction
{
    use AsFake;
    use AsObject;

    private ?int $lastExitCode = null;

    /**
     * @param  array<string, mixed>  $parameters
     */
    public function handle(string $commandId, array $parameters, Authenticatable $user): CommandPaletteResultData
    {
        DiagnosticsAuthorization::authorize(DiagnosticsPermission::ExecuteCommandPalettePage->value);

        $command = $this->authorizedCommand($commandId, $user);
        $this->authorizeConfirmation($command, $parameters);

        $validatedParameters = ValidateCommandPaletteParametersAction::run($command, $parameters);
        $run = $this->startRun(
            command: $command,
            parameters: $validatedParameters,
            user: $user,
            status: $command->runInBackground ? 'queued' : 'running',
        );

        if ($command->runInBackground) {
            return $this->dispatchBackgroundCommand($command, $validatedParameters, $run);
        }

        try {
            $result = $this->execute($command, $validatedParameters);
            $redactedBody = $this->redactOutput($result->body);

            $run->update([
                'status' => $result->successful ? 'succeeded' : 'failed',
                'output' => $redactedBody,
                'exit_code' => $this->lastExitCode,
                'finished_at' => now(),
            ]);

            return new CommandPaletteResultData(
                successful: $result->successful,
                title: $result->title,
                body: $redactedBody,
                url: $result->url,
                runId: $run->id,
            );
        } catch (Throwable $throwable) {
            $run->update([
                'status' => 'failed',
                'output' => $this->redactOutput($throwable->getMessage()),
                'finished_at' => now(),
            ]);

            throw $throwable;
        }
    }

    private function authorizedCommand(string $commandId, Authenticatable $user): CommandPaletteCommandData
    {
        $command = collect(DiscoverCommandPaletteCommandsAction::run())
            ->first(fn (CommandPaletteCommandData $paletteCommand): bool => $paletteCommand->id === $commandId);

        throw_unless($command instanceof CommandPaletteCommandData, AuthorizationException::class);

        // A command may name an ability its package defined, or a permission. A permission is asked of Capell's own roles.
        throw_if($command->ability !== null && ! (Gate::has($command->ability)
            ? Gate::forUser($user)->allows($command->ability)
            : CapellAbility::allowsFor($user, $command->ability)), AuthorizationException::class);

        return $command;
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function authorizeConfirmation(CommandPaletteCommandData $command, array $parameters): void
    {
        if (! $command->requiresConfirmation) {
            return;
        }

        throw_if(($parameters['_confirmed'] ?? false) !== true, AuthorizationException::class, 'This command requires confirmation before it can run.');
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function startRun(
        CommandPaletteCommandData $command,
        array $parameters,
        Authenticatable $user,
        string $status,
    ): CommandPaletteRun {
        return CommandPaletteRun::query()->create([
            'user_id' => $user->getAuthIdentifier(),
            'command_id' => $command->id,
            'command_label' => $command->label,
            'ability' => $command->ability,
            'status' => $status,
            'parameters' => $parameters,
            'started_at' => now(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function dispatchBackgroundCommand(
        CommandPaletteCommandData $command,
        array $parameters,
        CommandPaletteRun $run,
    ): CommandPaletteResultData {
        if ($command->type !== CommandPaletteType::Artisan || $command->command === null) {
            throw new RuntimeException(sprintf('Background command [%s] must define an Artisan command.', $command->id));
        }

        RunCommandPaletteArtisanJob::dispatch(
            runId: $this->runKey($run),
            command: $command->command,
        );

        return new CommandPaletteResultData(
            successful: true,
            title: (string) __('capell-diagnostics::package.command_palette_queued', ['label' => $command->label]),
            runId: $this->runKey($run),
        );
    }

    private function runKey(CommandPaletteRun $run): int
    {
        $key = $run->getKey();

        if (! is_int($key)) {
            throw new RuntimeException('Expected an integer command palette run key.');
        }

        return $key;
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function execute(CommandPaletteCommandData $command, array $parameters): CommandPaletteResultData
    {
        return match ($command->type) {
            CommandPaletteType::Navigation => $this->navigate($command),
            CommandPaletteType::Artisan => $this->runArtisanCommand($command, $parameters),
        };
    }

    private function navigate(CommandPaletteCommandData $command): CommandPaletteResultData
    {
        if ($command->url === null) {
            throw new RuntimeException(sprintf('Command [%s] does not define a URL.', $command->id));
        }

        return new CommandPaletteResultData(
            successful: true,
            title: $command->label,
            url: $command->url,
        );
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function runArtisanCommand(CommandPaletteCommandData $command, array $parameters): CommandPaletteResultData
    {
        if ($command->command === null) {
            throw new RuntimeException(sprintf('Command [%s] does not define an Artisan command.', $command->id));
        }

        $this->lastExitCode = Artisan::call($command->command, $parameters);
        $output = Artisan::output();

        return new CommandPaletteResultData(
            successful: $this->lastExitCode === 0,
            title: (string) __(
                $this->lastExitCode === 0
                    ? 'capell-diagnostics::package.command_palette_completed'
                    : 'capell-diagnostics::package.command_palette_failed',
                ['label' => $command->label],
            ),
            body: $output,
        );
    }

    private function redactOutput(?string $output): ?string
    {
        if ($output === null || $output === '') {
            return $output;
        }

        return RedactCommandPaletteOutputAction::run($output, RedactCommandPaletteOutputAction::OUTPUT_LIMIT);
    }
}
