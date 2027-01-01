<?php

declare(strict_types=1);

use Capell\Core\Enums\UrlTypeEnum;
use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Language;
use Capell\Core\Models\Page;
use Capell\Core\Models\PageUrl;
use Capell\Core\Models\Site;
use Capell\Core\Support\Creator\PageCreator;
use Capell\Core\Support\Publishing\PublishSentinel;
use Capell\Diagnostics\Actions\Dashboard\BuildCacheHealthAction;
use Capell\Diagnostics\Tests\Fixtures\PreparesDiagnosticsFixtureTables;
use Capell\HtmlCache\Models\CachedModelUrl;
use Capell\HtmlCache\Providers\HtmlCacheServiceProvider;
use Illuminate\Support\Facades\DB;

uses(PreparesDiagnosticsFixtureTables::class);

beforeEach(function (): void {
    app()->register(HtmlCacheServiceProvider::class);
    CapellCore::forcePackageInstalled(HtmlCacheServiceProvider::$packageName);

});

it('summarizes cache coverage for enabled non-redirect page URLs on a site', function (): void {
    config(['capell-html-cache.enabled' => true]);

    $currentTime = now()->toImmutable();
    $lastWarmedAt = $currentTime->subHour();

    $language = Language::factory()->create();
    $site = Site::factory()
        ->language($language)
        ->withTranslations($language, siteDomainData: [
            'domain' => 'cache-health.test',
            'scheme' => 'https',
            'path' => null,
            'default' => true,
        ])
        ->create(['name' => 'Cache Health']);
    $otherSite = Site::factory()->language($language)->withTranslations($language)->create();
    $siteDomain = $site->siteDomains()->where('language_id', $language->getKey())->firstOrFail();

    $cachedPage = Page::factory()->site($site)->withTranslations($language)->create();
    $stalePage = Page::factory()->site($site)->withTranslations($language)->create();
    $missingPage = Page::factory()->site($site)->withTranslations($language)->create();
    $redirectPage = Page::factory()->site($site)->withTranslations($language)->create();
    $disabledPage = Page::factory()->site($site)->withTranslations($language)->create();
    $otherSitePage = Page::factory()->site($otherSite)->withTranslations($language)->create();

    PageUrl::query()->delete();

    $cachedUrl = PageUrl::factory()->page($cachedPage)->site($site)->language($language)->state([
        'url' => '/cached',
        'status' => true,
        'updated_at' => $currentTime->subDays(2),
    ])->create();
    $staleUrl = PageUrl::factory()->page($stalePage)->site($site)->language($language)->state([
        'url' => '/stale',
        'status' => true,
        'updated_at' => $currentTime,
    ])->create();
    PageUrl::factory()->page($missingPage)->site($site)->language($language)->state([
        'url' => '/missing',
        'status' => true,
    ])->create();
    PageUrl::factory()->page($redirectPage)->site($site)->language($language)->state([
        'url' => '/redirect',
        'type' => UrlTypeEnum::Redirect,
        'status' => true,
    ])->create();
    PageUrl::factory()->page($disabledPage)->site($site)->language($language)->state([
        'url' => '/disabled',
        'status' => false,
    ])->create();
    PageUrl::factory()->page($otherSitePage)->site($otherSite)->language($language)->state([
        'url' => '/other-site',
        'status' => true,
    ])->create();

    CachedModelUrl::query()->create([
        'url' => 'https://cache-health.test/cached',
        'url_hash' => CachedModelUrl::hashUrl('https://cache-health.test/cached'),
        'path' => '/cached',
        'site_id' => $site->getKey(),
        'site_domain_id' => $siteDomain->getKey(),
        'language_id' => $language->getKey(),
        'cacheable_type' => $cachedUrl->getMorphClass(),
        'cacheable_id' => $cachedUrl->getKey(),
        'cached_at' => $lastWarmedAt,
        'last_seen_at' => $lastWarmedAt,
    ]);
    CachedModelUrl::query()->create([
        'url' => 'https://cache-health.test/stale',
        'url_hash' => CachedModelUrl::hashUrl('https://cache-health.test/stale'),
        'path' => '/stale',
        'site_id' => $site->getKey(),
        'site_domain_id' => $siteDomain->getKey(),
        'language_id' => $language->getKey(),
        'cacheable_type' => $staleUrl->getMorphClass(),
        'cacheable_id' => $staleUrl->getKey(),
        'cached_at' => now()->subDays(3),
        'last_seen_at' => now()->subDays(3),
    ]);

    $data = BuildCacheHealthAction::run($site);

    expect($data->siteId)->toBe($site->getKey())
        ->and($data->siteName)->toBe('Cache Health')
        ->and($data->totalEnabledUrls)->toBe(3)
        ->and($data->cachedCount)->toBe(1)
        ->and($data->staleCount)->toBe(1)
        ->and($data->missingCount)->toBe(1)
        ->and($data->lastWarmedAt)->toBe($lastWarmedAt->toIso8601String())
        ->and(collect($data->eligibilityReports)->pluck('url')->all())
        ->toContain(
            'https://cache-health.test/cached',
            'https://cache-health.test/stale',
            'https://cache-health.test/missing',
        )
        ->not->toContain('https://cache-health.test/redirect')->not->toContain('https://cache-health.test/disabled');
});

it('asks for the stored copies once, however many pages the site has', function (): void {
    $language = Language::factory()->create();
    $site = Site::factory()->language($language)->withTranslations($language)->create();
    Page::factory()->count(3)->site($site)->withTranslations($language)->create();

    DB::enableQueryLog();
    $data = BuildCacheHealthAction::run($site);
    $lookups = collect(DB::getQueryLog())
        ->filter(fn (array $query): bool => str_contains((string) $query['query'], 'cacheable_id'));
    DB::disableQueryLog();

    expect($data->totalEnabledUrls)->toBeGreaterThan(1)
        ->and($data->missingCount)->toBe($data->totalEnabledUrls)
        ->and($lookups->count())->toBeLessThan($data->totalEnabledUrls);
});

it('leaves out the not-found and maintenance pages, which are never cached', function (): void {
    $language = Language::factory()->create();
    $site = Site::factory()->language($language)->withTranslations($language)->create();
    $page = Page::factory()->site($site)->withTranslations($language)->create();
    $systemPages = [
        resolve(PageCreator::class)->createErrorPage($site, $site->getAllLanguages()),
        resolve(PageCreator::class)->createMaintenancePage($site, $site->getAllLanguages()),
    ];

    foreach ([$page, ...$systemPages] as $owner) {
        expect(PageUrl::query()->whereMorphedTo('pageable', $owner)->enabled()->count())->toBe(1);
    }

    $data = BuildCacheHealthAction::run($site);

    expect($data->totalEnabledUrls)->toBe(1)
        ->and($data->missingCount)->toBe(1)
        ->and($data->eligibilityReports)->toHaveCount(1);
});

it('leaves out drafts, scheduled and expired pages, which no visitor can open', function (): void {
    $language = Language::factory()->create();
    $site = Site::factory()->language($language)->withTranslations($language)->create();
    $published = Page::factory()->site($site)->withTranslations($language)->create();
    $draft = Page::factory()->site($site)->withTranslations($language)->create();
    $scheduled = Page::factory()->site($site)->withTranslations($language)->create();
    $expired = Page::factory()->site($site)->withTranslations($language)->create();

    Page::query()->whereKey($draft->getKey())->update(['visible_from' => PublishSentinel::draftValue()]);
    Page::query()->whereKey($scheduled->getKey())->update(['visible_from' => now()->addWeek()]);
    Page::query()->whereKey($expired->getKey())->update(['visible_until' => now()->subDay()]);

    foreach ([$published, $draft, $scheduled, $expired] as $owner) {
        expect(PageUrl::query()->whereMorphedTo('pageable', $owner)->enabled()->count())->toBe(1);
    }

    $data = BuildCacheHealthAction::run($site);

    expect($data->totalEnabledUrls)->toBe(1)
        ->and($data->missingCount)->toBe(1)
        ->and($data->eligibilityReports)->toHaveCount(1);
});

it('still counts when an extension that is off left its addresses behind', function (): void {
    $language = Language::factory()->create();
    $site = Site::factory()->language($language)->withTranslations($language)->create();
    Page::factory()->site($site)->withTranslations($language)->create();
    $leftBehind = Page::factory()->site($site)->withTranslations($language)->create();

    // An uninstalled extension keeps its rows, and nothing registers the class behind this name any more.
    PageUrl::query()->whereMorphedTo('pageable', $leftBehind)->update(['pageable_type' => 'record_of_an_extension_that_is_off']);

    $data = BuildCacheHealthAction::run($site);

    expect($data->totalEnabledUrls)->toBe(1)
        ->and($data->missingCount)->toBe(1);
});

it('returns unavailable cache health data when HTML Cache is disabled with an orphaned table', function (): void {
    $site = Site::factory()->create(['name' => 'Disabled HTML Cache']);

    CapellCore::forcePackageInstalled(HtmlCacheServiceProvider::$packageName, false);

    $data = BuildCacheHealthAction::run($site);

    expect($data->siteId)->toBe($site->getKey())
        ->and($data->siteName)->toBe('Disabled HTML Cache')
        ->and($data->totalEnabledUrls)->toBe(0)
        ->and($data->cachedCount)->toBe(0)
        ->and($data->staleCount)->toBe(0)
        ->and($data->missingCount)->toBe(0)
        ->and($data->lastWarmedAt)->toBeNull()
        ->and($data->eligibilityReports)->toBe([]);
});
