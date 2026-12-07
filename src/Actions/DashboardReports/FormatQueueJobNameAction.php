<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\DashboardReports;

use Illuminate\Support\Str;
use Lorisleiva\Actions\Action;

/**
 * Turns a queued job's class name into words a site owner can read:
 * "App\Actions\ClearCachedUrlsForModelAction" becomes "Clear cached urls for model".
 */
final class FormatQueueJobNameAction extends Action
{
    public function handle(string $jobName): string
    {
        // Already words, such as the translated "Unknown job": leave them alone.
        if (preg_match('/\s/', $jobName) === 1) {
            return $jobName;
        }

        $className = class_basename(Str::before($jobName, '@'));
        $baseName = (string) preg_replace('/(?<=.)(Action|Job)$/', '', $className);

        // Split on word boundaries but keep abbreviations whole: SendSMS becomes "Send SMS".
        $words = preg_split('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])|_/', $baseName) ?: [$baseName];
        $words = array_map(
            fn (string $word): string => preg_match('/^[A-Z0-9]{2,}$/', $word) === 1 ? $word : Str::lower($word),
            array_values(array_filter($words, fn (string $word): bool => $word !== '')),
        );

        return Str::ucfirst(implode(' ', $words));
    }
}
