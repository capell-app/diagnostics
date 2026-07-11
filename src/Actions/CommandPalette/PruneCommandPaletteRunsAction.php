<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\CommandPalette;

use Capell\Diagnostics\Models\CommandPaletteRun;
use Lorisleiva\Actions\Concerns\AsAction;

final class PruneCommandPaletteRunsAction
{
    use AsAction;

    public function handle(?int $retentionDays = null): int
    {
        $retentionDays ??= (int) config('capell-diagnostics.command_palette.retention_days', 30);

        return CommandPaletteRun::query()
            ->whereNotNull('finished_at')
            ->where('finished_at', '<', now()->subDays(max(1, $retentionDays)))
            ->delete();
    }
}
