<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\CommandPalette;

use Capell\Diagnostics\Models\CommandPaletteRun;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use UnexpectedValueException;

final class PruneCommandPaletteRunsAction
{
    use AsFake;
    use AsObject;

    public function handle(?int $retentionDays = null): int
    {
        $configuredRetentionDays = config('capell-diagnostics.command_palette.retention_days', 30);
        $retentionDays ??= is_int($configuredRetentionDays) ? $configuredRetentionDays : 30;

        $deleted = CommandPaletteRun::query()
            ->whereNotNull('finished_at')
            ->where('finished_at', '<', now()->subDays(max(1, $retentionDays)))
            ->delete();

        if (! is_int($deleted)) {
            throw new UnexpectedValueException('Expected an integer deleted run count.');
        }

        return $deleted;
    }
}
