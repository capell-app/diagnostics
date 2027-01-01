<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\CommandPalette;

use Capell\Diagnostics\Data\CommandPaletteCommandData;
use Capell\Diagnostics\Data\CommandPaletteRunData;
use Capell\Diagnostics\Enums\CommandPaletteType;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Models\CommandPaletteRun;
use Capell\Diagnostics\Support\DiagnosticsAuthorization;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The newest runs of the commands this person may run, with what each answered.
 *
 * @method static list<CommandPaletteRunData> run(Authenticatable $user, int $limit = 20)
 */
final class ListCommandPaletteRunsAction
{
    use AsFake;
    use AsObject;

    /** @return list<CommandPaletteRunData> */
    public function handle(Authenticatable $user, int $limit = 20): array
    {
        DiagnosticsAuthorization::authorize(DiagnosticsPermission::ExecuteCommandPalettePage->value);

        // Opening a page is recorded as a run too, but it answers nothing.
        $commands = collect(DiscoverCommandPaletteCommandsAction::run())
            ->filter(static fn (CommandPaletteCommandData $command): bool => $command->type === CommandPaletteType::Artisan
                && ($command->viewAbility === null || DiagnosticsAuthorization::allows($command->viewAbility))
                && $command->mayBeRunBy($user))
            ->keyBy('id');

        $runs = CommandPaletteRun::query()
            ->whereIn('command_id', $commands->keys()->all())
            ->latest('id')
            ->limit($limit)
            ->get();
        $names = $this->namesOf($runs);

        return array_values($runs->map(static fn (CommandPaletteRun $run): CommandPaletteRunData => new CommandPaletteRunData(
            id: $run->id,
            label: $commands->get($run->command_id)->label ?? $run->command_id,
            status: $run->status,
            ranBy: $names[$run->user_id] ?? null,
            startedAt: $run->started_at,
            // Runs stored by an earlier version were cleaned by its rules, so they are cleaned again before they are shown.
            answer: $run->output === null || trim($run->output) === '' ? null : RedactCommandPaletteOutputAction::run($run->output),
        ))->all());
    }

    /**
     * @param  Collection<int, CommandPaletteRun>  $runs
     * @return array<int|string, string>
     */
    private function namesOf(Collection $runs): array
    {
        $model = config('auth.providers.users.model');
        $ids = $runs->pluck('user_id')->filter()->unique()->values()->all();

        if ($ids === [] || ! is_string($model) || ! is_subclass_of($model, Model::class)) {
            return [];
        }

        $names = [];

        foreach ($model::query()->whereKey($ids)->get() as $user) {
            $key = $user->getKey();

            if ((is_int($key) || is_string($key)) && $user instanceof Authenticatable) {
                $names[$key] = Filament::getUserName($user);
            }
        }

        return $names;
    }
}
