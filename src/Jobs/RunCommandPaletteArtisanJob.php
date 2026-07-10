<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Jobs;

use Capell\Diagnostics\Actions\CommandPalette\RedactCommandPaletteOutputAction;
use Capell\Diagnostics\Models\CommandPaletteRun;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Throwable;

final class RunCommandPaletteArtisanJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /**
     * @param  array<string, mixed>  $parameters
     */
    public function __construct(
        public readonly int $runId,
        public readonly string $command,
        public readonly array $parameters,
    ) {}

    public function handle(): void
    {
        $run = CommandPaletteRun::query()->findOrFail($this->runId);
        $run->update(['status' => 'running']);

        try {
            $exitCode = Artisan::call($this->command, $this->parameters);
            $output = RedactCommandPaletteOutputAction::run(Str::limit(Artisan::output(), 4000, ''));

            $run->update([
                'status' => $exitCode === 0 ? 'succeeded' : 'failed',
                'output' => $output,
                'exit_code' => $exitCode,
                'finished_at' => now(),
            ]);
        } catch (Throwable $throwable) {
            $run->update([
                'status' => 'failed',
                'output' => RedactCommandPaletteOutputAction::run(Str::limit($throwable->getMessage(), 4000, '')),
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
                    ? RedactCommandPaletteOutputAction::run(Str::limit($throwable->getMessage(), 4000, ''))
                    : null,
                'finished_at' => now(),
            ]);
    }
}
