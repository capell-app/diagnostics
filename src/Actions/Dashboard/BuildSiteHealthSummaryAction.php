<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\Dashboard;

use Capell\Admin\Contracts\Dashboard\ContentHealthDataProvider;
use Capell\Admin\Data\Dashboard\ContentHealthIssueData;
use Capell\Admin\Enums\SetupHealthEnum;
use Capell\Admin\Support\AdminPanelEntrypoint;
use Capell\Diagnostics\Actions\Health\RunExtensionHealthChecksAction;
use Capell\Diagnostics\Data\Dashboard\SetupCheckData;
use Capell\Diagnostics\Data\Dashboard\SiteHealthOutcomeData;
use Capell\Diagnostics\Data\Dashboard\SiteHealthSummaryData;
use Capell\Diagnostics\Data\Health\HealthCheckResultData;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Enums\HealthCheckImplementationStatus;
use Capell\Diagnostics\Enums\HealthOutcomeStatus;
use Capell\Diagnostics\Enums\SiteHealthHeadline;
use Capell\Diagnostics\Filament\Pages\SystemHealthPage;
use Capell\Diagnostics\Support\DiagnosticsAuthorization;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Spatie\LaravelData\DataCollection;
use Throwable;

/**
 * Builds the dashboard site-health summary from setup checks, content
 * checks, and the already-registered extension health-check declarations —
 * the same extenders {@see RunExtensionHealthChecksAction} already runs for
 * the System Health page and the `capell:diagnostics:health` command.
 *
 * This does not invent a second check registry and does not import any
 * package-specific class: extension checks are discovered generically from
 * installed manifests, exactly as they already are. It also never records a
 * snapshot or runs an artisan command — evaluating a declared check's
 * `runDiagnostics()` method is a plain PHP call, not command execution, and
 * this action leaves recording/scheduling to the existing console command.
 */
final class BuildSiteHealthSummaryAction
{
    use AsFake;
    use AsObject;

    public function handle(): SiteHealthSummaryData
    {
        $systemHealthUrl = $this->systemHealthUrl();

        $outcomes = [
            ...$this->setupOutcomes(),
            ...$this->contentOutcomes(),
            ...$this->extensionOutcomes($systemHealthUrl),
        ];

        $issues = array_values(array_filter(
            $outcomes,
            static fn (SiteHealthOutcomeData $outcome): bool => ! $outcome->status->isHealthy(),
        ));

        usort(
            $issues,
            static fn (SiteHealthOutcomeData $left, SiteHealthOutcomeData $right): int => $left->status->rank() <=> $right->status->rank(),
        );

        $healthy = array_values(array_filter(
            $outcomes,
            static fn (SiteHealthOutcomeData $outcome): bool => $outcome->status->isHealthy(),
        ));

        return new SiteHealthSummaryData(
            headline: $this->headlineFor($outcomes),
            issues: SiteHealthOutcomeData::collect($issues, DataCollection::class),
            healthy: SiteHealthOutcomeData::collect($healthy, DataCollection::class),
            systemHealthUrl: $systemHealthUrl,
        );
    }

    /**
     * @return list<SiteHealthOutcomeData>
     */
    private function setupOutcomes(): array
    {
        $setupHealth = BuildSetupHealthAction::run();

        return array_values($setupHealth->checks
            ->toCollection()
            ->map(function (SetupCheckData $check): SiteHealthOutcomeData {
                $status = match ($check->status) {
                    SetupHealthEnum::Green => HealthOutcomeStatus::Healthy,
                    SetupHealthEnum::Amber => HealthOutcomeStatus::Warning,
                    default => HealthOutcomeStatus::Failing,
                };

                return new SiteHealthOutcomeData(
                    id: 'setup.' . $check->id,
                    label: $check->label,
                    status: $status,
                    reason: $status->isHealthy() ? null : (string) __('capell-diagnostics::package.dashboard_reason_setup_incomplete'),
                    actionUrl: $check->fixUrl,
                    actionLabel: $check->fixLabel,
                );
            })
            ->all());
    }

    /**
     * @return list<SiteHealthOutcomeData>
     */
    private function contentOutcomes(): array
    {
        return array_values(resolve(ContentHealthDataProvider::class)
            ->build()
            ->issues
            ->toCollection()
            ->map(function (ContentHealthIssueData $issue): SiteHealthOutcomeData {
                $status = $issue->count > 0 ? HealthOutcomeStatus::Warning : HealthOutcomeStatus::Healthy;

                return new SiteHealthOutcomeData(
                    id: 'content.' . $issue->id,
                    label: $issue->label,
                    status: $status,
                    reason: $status->isHealthy() ? null : (string) __('capell-diagnostics::package.dashboard_reason_content_needs_review', [
                        'count' => $issue->count,
                    ]),
                    actionUrl: $issue->filterUrl,
                    actionLabel: $status->isHealthy() || $issue->filterUrl === null ? null : (string) __('capell-diagnostics::package.dashboard_action_review'),
                );
            })
            ->all());
    }

    /**
     * @return list<SiteHealthOutcomeData>
     */
    private function extensionOutcomes(?string $systemHealthUrl): array
    {
        try {
            $report = RunExtensionHealthChecksAction::run();
        } catch (Throwable $throwable) {
            report($throwable);

            // Checks that could not run are not checks that passed.
            return [new SiteHealthOutcomeData(
                id: 'extension.checks',
                label: (string) __('capell-diagnostics::package.dashboard_extension_checks_label'),
                status: HealthOutcomeStatus::Unavailable,
                reason: (string) __('capell-diagnostics::package.dashboard_extension_checks_failed'),
            )];
        }

        return array_values($report->checks
            ->toCollection()
            ->map(function (HealthCheckResultData $check) use ($systemHealthUrl): SiteHealthOutcomeData {
                $status = $this->extensionStatus($check);

                return new SiteHealthOutcomeData(
                    id: 'extension.' . $check->packageName . '.' . $check->key,
                    label: $check->label !== '' ? $check->label : $check->key,
                    status: $status,
                    reason: $status->isHealthy() ? null : $this->extensionReason($check),
                    actionUrl: $status->isHealthy() ? null : $systemHealthUrl,
                    actionLabel: $status->isHealthy() || $systemHealthUrl === null ? null : (string) __('capell-diagnostics::package.dashboard_action_review_system_health'),
                );
            })
            ->all());
    }

    private function extensionStatus(HealthCheckResultData $check): HealthOutcomeStatus
    {
        return match (true) {
            $check->implementationStatus === HealthCheckImplementationStatus::Broken => HealthOutcomeStatus::Unavailable,
            $check->implementationStatus === HealthCheckImplementationStatus::Stub => HealthOutcomeStatus::Unknown,
            $check->failed() && strtolower($check->severity) === 'critical' => HealthOutcomeStatus::Failing,
            $check->failed() => HealthOutcomeStatus::Warning,
            default => HealthOutcomeStatus::Healthy,
        };
    }

    private function extensionReason(HealthCheckResultData $check): string
    {
        if ($check->message !== null && $check->message !== '') {
            return $check->message;
        }

        return (string) __('capell-diagnostics::package.dashboard_reason_extension_unavailable', [
            'package' => $check->packageName,
        ]);
    }

    /**
     * @param  list<SiteHealthOutcomeData>  $outcomes
     */
    private function headlineFor(array $outcomes): SiteHealthHeadline
    {
        $statuses = array_map(
            static fn (SiteHealthOutcomeData $outcome): HealthOutcomeStatus => $outcome->status,
            $outcomes,
        );

        if (in_array(HealthOutcomeStatus::Failing, $statuses, true) || in_array(HealthOutcomeStatus::Unavailable, $statuses, true)) {
            return SiteHealthHeadline::NeedsAttention;
        }

        if (in_array(HealthOutcomeStatus::Warning, $statuses, true) || in_array(HealthOutcomeStatus::Unknown, $statuses, true)) {
            return SiteHealthHeadline::Review;
        }

        return SiteHealthHeadline::Healthy;
    }

    private function systemHealthUrl(): ?string
    {
        if (! DiagnosticsAuthorization::allows(DiagnosticsPermission::ViewSystemHealthPage->value)) {
            return null;
        }

        try {
            return SystemHealthPage::getUrl(panel: AdminPanelEntrypoint::panel());
        } catch (Throwable) {
            return null;
        }
    }
}
