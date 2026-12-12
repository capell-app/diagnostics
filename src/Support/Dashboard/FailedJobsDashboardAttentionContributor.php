<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Support\Dashboard;

use Capell\Admin\Contracts\Dashboard\DashboardAttentionContributor;
use Capell\Admin\Data\Dashboard\DashboardAttentionItemData;
use Capell\Admin\Support\Dashboard\DashboardSiteEvaluator;
use Capell\Core\Models\Site;
use Capell\Diagnostics\Actions\DashboardReports\BuildQueueHealthQueryAction;
use Capell\Diagnostics\Filament\Pages\QueueHealthPage;
use Capell\Diagnostics\Models\FailedJob;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Cache;
use Override;
use Throwable;

/**
 * Adds "N failed background jobs" to the dashboard's Site needs attention list while any
 * background job has failed, linking to the Failed tab of Background jobs.
 *
 * Failed jobs belong to the whole installation, but each item belongs to a site, and the list
 * is built site by site. The item is attached to the first site the actor can reach, so it
 * appears once rather than once per site.
 */
final readonly class FailedJobsDashboardAttentionContributor implements DashboardAttentionContributor
{
    public const string KEY = 'diagnostics-failed-jobs';

    public const string COUNT_CACHE_KEY = 'capell-diagnostics.dashboard.failed-job-count';

    public const int COUNT_CACHE_SECONDS = 60;

    #[Override]
    public function build(Authenticatable $actor, ?int $siteId, ?string $language): array
    {
        // Background jobs checks the signed-in user, so only that user's dashboard gets the item.
        if (auth()->id() !== $actor->getAuthIdentifier() || ! QueueHealthPage::canAccess()) {
            return [];
        }

        $anchorSiteId = resolve(DashboardSiteEvaluator::class)->siteIds($actor)[0] ?? null;

        if ($anchorSiteId === null || ($siteId !== null && $siteId !== $anchorSiteId)) {
            return [];
        }

        $count = $this->failedJobCount();

        if ($count === 0) {
            return [];
        }

        return [new DashboardAttentionItemData(
            key: self::KEY,
            // Stays the same while jobs keep failing, so a changing count is not a new issue.
            fingerprint: hash('sha256', self::KEY),
            urgent: true,
            title: trans_choice('capell-diagnostics::package.dashboard_failed_jobs', $count, ['count' => $count]),
            siteId: $anchorSiteId,
            siteName: $this->siteName($anchorSiteId),
            description: (string) __('capell-diagnostics::package.dashboard_failed_jobs_description'),
            reasons: [],
            url: QueueHealthPage::getUrl(['tab' => 'failed']),
        )];
    }

    private function siteName(int $siteId): string
    {
        $name = Site::query()->whereKey($siteId)->value('name');

        return is_string($name) ? $name : '';
    }

    /** A raw count shared by everyone for a minute, since the list is built on every dashboard view. */
    private function failedJobCount(): int
    {
        try {
            return (int) Cache::remember(self::COUNT_CACHE_KEY, self::COUNT_CACHE_SECONDS, static function (): int {
                $query = resolve(BuildQueueHealthQueryAction::class)->handle('failed');

                return $query->getModel() instanceof FailedJob ? $query->toBase()->getCountForPagination() : 0;
            });
        } catch (Throwable) {
            return 0;
        }
    }
}
