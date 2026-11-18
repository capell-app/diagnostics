<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Jobs;

use Capell\Diagnostics\Actions\CommandPalette\RedactCommandPaletteOutputAction;
use Capell\Diagnostics\Models\CommandPaletteRun;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Throwable;

final class RunCommandPaletteArtisanJob implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $runId,
        public readonly string $command,
    ) {}

    public function handle(): void
    {
        $run = CommandPaletteRun::query()->findOrFail($this->runId);
        $parameters = is_array($run->parameters) ? $run->parameters : [];
        $run->update(['status' => 'running']);

        try {
            $exitCode = Artisan::call($this->command, $parameters);
            $output = RedactCommandPaletteOutputAction::run(Artisan::output(), RedactCommandPaletteOutputAction::OUTPUT_LIMIT);

            $run->update([
                'status' => $exitCode === 0 ? 'succeeded' : 'failed',
                'output' => $output,
                'exit_code' => $exitCode,
                'finished_at' => now(),
            ]);
        } catch (Throwable $throwable) {
            $run->update([
                'status' => 'failed',
                'output' => RedactCommandPaletteOutputAction::run($throwable->getMessage(), RedactCommandPaletteOutputAction::OUTPUT_LIMIT),
                'finished_at' => now(),
            ]);

            throw $throwable;
        }
    }

    public function failed(?Throwable $throwable): void
    {
        CommandPaletteRun::query()
            ->whereKey($this->runId)
            ->whereNull('finished_at')
            ->update([
                'status' => 'failed',
                'output' => $throwable instanceof Throwable
                    ? RedactCommandPaletteOutputAction::run($throwable->getMessage(), RedactCommandPaletteOutputAction::OUTPUT_LIMIT)
                    : null,
                'finished_at' => now(),
            ]);
    }
}
