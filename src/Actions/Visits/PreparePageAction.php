<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\Visits;

use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Site;
use Capell\Core\Support\Permissions\SiteAccess;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Enums\PreparedPage;
use Capell\Diagnostics\Models\PageVisit;
use Capell\Diagnostics\Support\DiagnosticsAuthorization;
use Capell\HtmlCache\Actions\MarkCachedUrlStaleAction;
use Capell\HtmlCache\Actions\ProcessStaleHtmlCacheAction;
use Capell\HtmlCache\Providers\HtmlCacheServiceProvider;
use Capell\HtmlCache\Support\HtmlCacheAuthorization;
use Illuminate\Auth\Access\AuthorizationException;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Throwable;

/**
 * Has HTML Cache make the stored page of a visited address again, in the background.
 *
 * @method static PreparedPage run(int $siteId, string $address)
 */
final class PreparePageAction
{
    use AsFake;
    use AsObject;

    public static function isPossible(int $siteId): bool
    {
        if (! self::hasBackgroundQueue() || config('capell-html-cache.enabled', true) !== true || ! CapellCore::isPackageInstalled(HtmlCacheServiceProvider::$packageName)) {
            return false;
        }

        $site = SiteAccess::current()->query(Site::class)->find($siteId);

        return $site instanceof Site && HtmlCacheAuthorization::canClearForSite(auth()->user(), $site);
    }

    public function handle(int $siteId, string $address): PreparedPage
    {
        DiagnosticsAuthorization::authorize(DiagnosticsPermission::ViewSpeedAndErrorsPage->value);
        // Only an address of this site that somebody visited, so nobody can have any other one fetched.
        throw_unless(
            self::isPossible($siteId) && PageVisit::query()->where('site_id', $siteId)->where('day', '>=', PageVisit::firstDay(31))->where('address', $address)->exists(),
            AuthorizationException::class,
        );

        if (MarkCachedUrlStaleAction::run($address, 'manual') === 0) {
            return PreparedPage::NotPossible;
        }

        try {
            ProcessStaleHtmlCacheAction::dispatch();
        } catch (Throwable $throwable) {
            // The queue itself is away.
            report($throwable);

            return PreparedPage::Failed;
        }

        return PreparedPage::Started;
    }

    /** Without one the page would be made inside this very request, where HTML Cache refuses to store it. */
    private static function hasBackgroundQueue(): bool
    {
        $connection = config('queue.default');

        return is_string($connection) && ! in_array(config('queue.connections.' . $connection . '.driver'), ['sync', 'deferred', 'null', null], true);
    }
}
