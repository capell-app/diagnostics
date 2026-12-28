<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\Dashboard;

use Capell\Core\Actions\ResolvePublicPageableMorphTypesAction;
use Capell\Core\Enums\UrlTypeEnum;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\PageUrl;
use Capell\Core\Models\Site;
use Capell\Core\Support\TableName;
use Capell\Diagnostics\Data\Dashboard\CacheHealthData;
use Capell\HtmlCache\Actions\BuildHtmlCacheEligibilityReportAction;
use Capell\HtmlCache\Models\CachedModelUrl;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;

/**
 * @method static CacheHealthData run(Site $site)
 */
final class BuildCacheHealthAction
{
    use AsFake;
    use AsObject;

    public function handle(Site $site): CacheHealthData
    {
        if (
            ! CapellCore::isPackageInstalled('capell-app/html-cache')
            || ! Schema::hasTable(TableName::resolve('cached_model_urls'))
        ) {
            return new CacheHealthData(
                totalEnabledUrls: 0,
                cachedCount: 0,
                staleCount: 0,
                missingCount: 0,
                lastWarmedAt: null,
                siteId: $site->id,
                siteName: $site->name,
            );
        }

        $query = $this->storablePageUrls($site)
            ->select(['id', 'site_id', 'language_id', 'url', 'type', 'status', 'updated_at'])
            ->with(['siteDomain']);

        $totalEnabledUrls = (clone $query)->count();

        $cachedCount = 0;
        $staleCount = 0;
        $missingCount = 0;
        $newestTimestamp = null;

        foreach ($query->lazyById(500) as $pageUrl) {
            $cachedUrl = CachedModelUrl::query()
                ->where('cacheable_type', $pageUrl->getMorphClass())
                ->where('cacheable_id', $pageUrl->getKey())
                ->latest('cached_at')
                ->first();

            if (! $cachedUrl instanceof CachedModelUrl || $cachedUrl->cached_at === null) {
                $missingCount++;

                continue;
            }

            $cachedAtTimestamp = $cachedUrl->cached_at->getTimestamp();
            if ($newestTimestamp === null || $cachedAtTimestamp > $newestTimestamp) {
                $newestTimestamp = $cachedAtTimestamp;
            }

            $pageUpdatedAt = $pageUrl->updated_at;

            if ($pageUpdatedAt !== null && $cachedAtTimestamp < $pageUpdatedAt->getTimestamp()) {
                $staleCount++;
            } else {
                $cachedCount++;
            }
        }

        $lastWarmedAt = $newestTimestamp !== null
            ? CarbonImmutable::createFromTimestamp($newestTimestamp)->toIso8601String()
            : null;

        return new CacheHealthData(
            totalEnabledUrls: $totalEnabledUrls,
            cachedCount: $cachedCount,
            staleCount: $staleCount,
            missingCount: $missingCount,
            lastWarmedAt: $lastWarmedAt,
            siteId: $site->id,
            siteName: $site->name,
            eligibilityReports: $this->eligibilityReports($site),
        );
    }

    /**
     * The addresses HTML Cache can store: those a visitor can open. Redirects have no page of their own, a draft is not
     * public yet, and every site has a not-found and a maintenance page: counted, they would be missing for good.
     *
     * The page types are named, because an extension that is off leaves its addresses behind and its type has no class.
     *
     * @return Builder<PageUrl>
     */
    private function storablePageUrls(Site $site): Builder
    {
        return PageUrl::query()
            ->where('site_id', $site->id)
            ->enabled()
            ->where(function (Builder $query): void {
                $query->whereNull('type')
                    ->orWhere('type', '!=', UrlTypeEnum::Redirect->value);
            })
            ->whereHasMorph(
                'pageable',
                ResolvePublicPageableMorphTypesAction::run(),
                fn (BuilderContract $query): BuilderContract => $query
                    ->whereHas(
                        'blueprint',
                        fn (BuilderContract $query): BuilderContract => $query->enabled()->accessible(),
                    )
                    ->publishedDate(),
            );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function eligibilityReports(Site $site): array
    {
        return array_values($this->storablePageUrls($site)
            ->with(['siteDomain', 'pageable'])
            ->limit(5)
            ->get()
            ->map(function (PageUrl $pageUrl): array {
                $siteDomain = $pageUrl->siteDomain;

                if ($siteDomain === null) {
                    return BuildHtmlCacheEligibilityReportAction::run(
                        Request::create($pageUrl->url, \Symfony\Component\HttpFoundation\Request::METHOD_GET),
                        pageUrl: $pageUrl,
                    )->toArray();
                }

                $url = rtrim($siteDomain->full_url, '/') . $pageUrl->url;

                return BuildHtmlCacheEligibilityReportAction::run(
                    Request::create($url, \Symfony\Component\HttpFoundation\Request::METHOD_GET),
                    pageUrl: $pageUrl,
                )->toArray();
            })
            ->filter()
            ->values()
            ->all());
    }
}
