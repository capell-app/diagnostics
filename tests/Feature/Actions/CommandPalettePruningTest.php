<?php

declare(strict_types=1);

use Capell\Diagnostics\Actions\CommandPalette\PruneCommandPaletteRunsAction;
use Capell\Diagnostics\Models\CommandPaletteRun;

it('prunes completed command palette runs outside retention', function (): void {
    $stale = CommandPaletteRun::query()->create([
        'command_id' => 'stale',
        'command_label' => 'Stale command',
        'status' => 'completed',
        'started_at' => now()->subDays(31),
        'finished_at' => now()->subDays(31),
    ]);
    $running = CommandPaletteRun::query()->create([
        'command_id' => 'running',
        'command_label' => 'Running command',
        'status' => 'running',
        'started_at' => now()->subDays(31),
    ]);

    expect(PruneCommandPaletteRunsAction::run(30))->toBe(1)
        ->and(CommandPaletteRun::query()->find($stale->getKey()))->toBeNull()
        ->and(CommandPaletteRun::query()->find($running->getKey()))->not->toBeNull();
});
