<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\Visits;

use Capell\Admin\Support\SiteScope;
use Capell\Core\Actions\LoadSiteDomainFromUrlAction;
use Capell\Core\Actions\SiteDomains\LoadSiteRoutingCandidatesAction;
use Capell\Core\Contracts\RedirectResolver;
use Capell\Core\Models\Language;
use Capell\Core\Models\PageUrl;
use Capell\Core\Models\Site;
use Capell\Diagnostics\Data\Visits\SpeedAndErrorsData;
use Capell\Diagnostics\Data\Visits\VisitedPageData;
use Capell\Diagnostics\Models\PageVisit;
use Capell\Diagnostics\Support\Visits\VisitSettings;
use Capell\Diagnostics\Support\Visits\WeightedVisits;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * The slowest pages, the pages with errors and the missing addresses of the sites the signed-in person may see.
 *
 * @method static SpeedAndErrorsData run(int $days = 7, ?int $siteId = null)
 */
final class BuildSpeedAndErrorsAction
{
    use AsFake;
    use AsObject;

    /** One slow visit can be the first after an update, and one wrong address a slip of the finger. */
    public const int MORE_THAN_ONCE = 2;

    private const int SHOWN = 10;

    /** Some missing addresses lead somewhere by now, so more are read than shown. */
    private const int READ = 20;

    /** With fewer recorded visits than this the usual time would be a guess. */
    private const int ENOUGH_VISITS = 5;

    public function handle(int $days = 7, ?int $siteId = null): SpeedAndErrorsData
    {
        return new SpeedAndErrorsData(
            slow: $this->slow($days, $siteId),
            failed: $this->often($this->visits($days, $siteId)->where('status', '>=', 500), rows: 1, isExact: true),
            missing: $this->stillMissing($this->often($this->visits($days, $siteId)->whereIn('status', [404, 410]), rows: self::MORE_THAN_ONCE, isExact: false)),
        );
    }

    /** @return list<VisitedPageData> */
    private function slow(int $days, ?int $siteId): array
    {
        $rows = $this->visits($days, $siteId)
            ->where('status', '<', 400)
            ->where('milliseconds', '>=', VisitSettings::slowMilliseconds())
            ->selectRaw('site_id, address, sum(weight) as visits, max(milliseconds) as longest, max(day) as last_day')
            ->groupBy('site_id', 'address')
            ->havingRaw('sum(weight) >= ?', [self::MORE_THAN_ONCE])
            ->orderByDesc('visits')
            ->orderByDesc('longest')
            ->orderBy('address')
            ->limit(self::SHOWN)
            ->toBase()
            ->get();

        $usual = $this->usualTimes($rows->pluck('address'), $days, $siteId);

        return array_values($rows->map(static fn (object $row): VisitedPageData => new VisitedPageData(
            siteId: (int) $row->site_id,
            address: (string) $row->address,
            times: (int) $row->visits,
            lastDay: substr((string) $row->last_day, 0, 10),
            usualMilliseconds: $usual[$row->site_id . ' ' . $row->address] ?? null,
            longestMilliseconds: (int) $row->longest,
        ))->all());
    }

    /**
     * @param  Collection<int, mixed>  $addresses
     * @return array<string, int|null>
     */
    private function usualTimes(Collection $addresses, int $days, ?int $siteId): array
    {
        if ($addresses->isEmpty()) {
            return [];
        }

        $times = [];
        $recorded = [];

        $this->visits($days, $siteId)
            ->where('status', '<', 400)
            ->whereIn('address', $addresses->all())
            ->selectRaw('site_id, address, milliseconds, sum(weight) as visits, count(*) as recorded')
            ->groupBy('site_id', 'address', 'milliseconds')
            ->toBase()
            ->cursor()
            ->each(function (object $row) use (&$times, &$recorded): void {
                $key = $row->site_id . ' ' . $row->address;
                $times[$key] ??= new WeightedVisits;
                $times[$key]->add((int) $row->milliseconds, (int) $row->visits);
                $recorded[$key] = ($recorded[$key] ?? 0) + (int) $row->recorded;
            });

        $usual = [];

        foreach ($times as $key => $visits) {
            $usual[$key] = $recorded[$key] >= self::ENOUGH_VISITS ? $visits->within(0.5) : null;
        }

        return $usual;
    }

    /**
     * @param  Builder<PageVisit>  $visits
     * @return list<VisitedPageData>
     */
    private function often(Builder $visits, int $rows, bool $isExact): array
    {
        return array_values($visits
            ->selectRaw('site_id, address, sum(weight) as visits, max(day) as last_day')
            ->groupBy('site_id', 'address')
            ->havingRaw('count(*) >= ?', [$rows])
            ->orderByDesc('visits')
            ->orderBy('address')
            ->limit($isExact ? self::SHOWN : self::READ)
            ->toBase()
            ->get()
            ->map(static fn (object $row): VisitedPageData => new VisitedPageData(
                siteId: (int) $row->site_id,
                address: (string) $row->address,
                times: (int) $row->visits,
                lastDay: substr((string) $row->last_day, 0, 10),
                isExact: $isExact,
            ))->all());
    }

    /**
     * Leaves out what has a page or a redirect since then.
     *
     * @param  list<VisitedPageData>  $pages
     * @return list<VisitedPageData>
     */
    private function stillMissing(array $pages): array
    {
        if ($pages === []) {
            return [];
        }

        $sites = LoadSiteRoutingCandidatesAction::run();
        $languages = Language::query()->findMany($sites->flatMap(static fn (Site $site): Collection => $site->siteDomains->pluck('language_id'))->unique())->keyBy('id');
        $redirects = resolve(RedirectResolver::class);

        $missing = array_filter($pages, static function (VisitedPageData $page) use ($sites, $languages, $redirects): bool {
            [$domain, $path] = LoadSiteDomainFromUrlAction::run($page->address, $sites) ?? [null, ''];
            $site = $sites->firstWhere('id', $domain?->site_id);
            $language = $languages->get($domain?->language_id);
            $path = '/' . trim($path, '/');

            // Its domain is gone, so there is nothing left to mend here.
            if (! $site instanceof Site || ! $language instanceof Language) {
                return false;
            }

            return ! PageUrl::query()->where('site_id', $site->id)->where('language_id', $language->id)->where('url', $path)->enabled()->exists()
                && $redirects->resolve($site, $language, $path) === null;
        });

        return array_slice(array_values($missing), 0, self::SHOWN);
    }

    /** @return Builder<PageVisit> */
    private function visits(int $days, ?int $siteId): Builder
    {
        return SiteScope::applyForCurrentActor(PageVisit::query())
            ->where('day', '>=', PageVisit::firstDay($days))
            ->when($siteId !== null, fn (Builder $query): Builder => $query->where('site_id', $siteId));
    }
}
