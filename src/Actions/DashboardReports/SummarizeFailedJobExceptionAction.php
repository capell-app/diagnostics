<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\DashboardReports;

use Capell\Diagnostics\Actions\CommandPalette\RedactCommandPaletteOutputAction;
use Illuminate\Support\Str;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static string run(?string $exception)
 */
final class SummarizeFailedJobExceptionAction
{
    use AsFake;
    use AsObject;

    public function handle(?string $exception): string
    {
        $summary = trim((string) Str::of($exception ?? '')->before("\n"));

        if ($summary === '') {
            return (string) __('capell-diagnostics::package.unknown_exception');
        }

        $summary = preg_replace('/\s+in\s+.+?:\d+$/', '', $summary) ?? $summary;
        $summary = preg_replace('/\s+\{.*\}$/', '', $summary) ?? $summary;
        $summary = preg_replace('/\s+/', ' ', $summary) ?? $summary;

        // The words of an error can quote an address with its password, or a key.
        return Str::limit(RedactCommandPaletteOutputAction::run($summary), 240);
    }
}
