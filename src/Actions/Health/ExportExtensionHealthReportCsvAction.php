<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\Health;

use Capell\Diagnostics\Data\Health\ExtensionHealthReportData;
use Capell\Diagnostics\Data\Health\HealthCheckResultData;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use RuntimeException;

/**
 * @method static string run(ExtensionHealthReportData $report)
 */
final class ExportExtensionHealthReportCsvAction
{
    use AsFake;
    use AsObject;

    public function handle(ExtensionHealthReportData $report): string
    {
        $stream = fopen('php://temp', 'r+');

        throw_unless(is_resource($stream), RuntimeException::class, 'Unable to open temporary CSV stream.');

        fputcsv($stream, [
            'type',
            'status',
            'score',
            'worst_severity',
            'package',
            'key',
            'label',
            'class',
            'severity',
            'surface',
            'coverage',
            'implementation',
            'passed',
            'message',
            'declared',
            'implemented',
            'stub',
            'broken',
            'executed',
            'passed_count',
            'failed_count',
        ]);

        fputcsv($stream, [
            'summary',
            $report->overallStatus,
            (string) $report->healthScore,
            $report->worstSeverity ?? '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            '',
            (string) $report->declaredCount,
            (string) $report->implementedCount,
            (string) $report->stubCount,
            (string) $report->brokenCount,
            (string) $report->executedCount,
            (string) $report->passedCount,
            (string) $report->failedCount,
        ]);

        $report->checks
            ->toCollection()
            ->each(function (HealthCheckResultData $check) use ($stream): void {
                fputcsv($stream, [
                    'check',
                    '',
                    '',
                    '',
                    $check->packageName,
                    $check->key,
                    $check->label,
                    $check->className,
                    $check->severity,
                    $check->surface,
                    implode('|', $check->coverage),
                    $check->implementationStatus->value,
                    $this->csvBoolean($check->passed),
                    $check->message ?? '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                    '',
                ]);
            });

        rewind($stream);

        $contents = stream_get_contents($stream);

        fclose($stream);

        return is_string($contents) ? rtrim($contents) : '';
    }

    private function csvBoolean(?bool $value): string
    {
        return match ($value) {
            true => 'true',
            false => 'false',
            null => '',
        };
    }
}
