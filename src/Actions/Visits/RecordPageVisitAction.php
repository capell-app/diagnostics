<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\Visits;

use Capell\Core\Actions\LoadSiteDomainFromUrlAction;
use Capell\Core\Enums\Database\DatabaseFamily;
use Capell\Core\Models\Site;
use Capell\Core\Models\SiteDomain;
use Capell\Core\Support\Database\DatabasePlatformRegistry;
use Capell\Core\Support\Database\QueryDialects\LockWaitStatements;
use Capell\Diagnostics\Models\PageVisit;
use Capell\Diagnostics\Support\Visits\VisitedAddress;
use Capell\Diagnostics\Support\Visits\VisitLimit;
use Capell\Diagnostics\Support\Visits\VisitSettings;
use Capell\HtmlCache\Http\Middleware\HtmlCacheMiddleware;
use Capell\HtmlCache\Support\Cache\PrivateRoutes\PrivateApplicationRoute;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\LostConnectionDetector;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** Writes down one visit to a public page after the visitor has it. Who asked, with what and from where is not in it. */
final readonly class RecordPageVisitAction
{
    /** Milliseconds a row may wait for a database somebody else is writing to. */
    private const int LONGEST_WAIT = 1000;

    /** Longer than any page may take, and small enough to be multiplied with a weight. */
    private const int LONGEST_VISIT = 600_000;

    /** What a link carries that was made for one person or one preview. */
    private const array PERSONAL_PARAMETERS = ['signature', 'token', '__theme_preview', 'preview'];

    /** A route says what it is for in its name, in any language of the address. Better one page too many than one too few. */
    private const string PERSONAL_ROUTE = '/(?:^|[.:_-])(?:passwords?|resets?|verif\w*|confirm\w*|activat\w*|(?:un)?subscri\w*|opt-?(?:in|out)|invit\w*|tokens?|magic\w*|signed|share[ds]?|previews?|vouchers?|coupons?|redeem\w*|downloads?)(?:$|[.:_-])/i';

    public function __construct(private DatabasePlatformRegistry $platforms) {}

    public function handle(Request $request, Response $response, int $milliseconds, bool $alwaysKept): void
    {
        $path = '/' . trim($request->getPathInfo(), '/');

        if (! $this->isPublicPage($request) || ! $this->isPageAnswer($response) || ! VisitedAddress::isRecordable($path)) {
            return;
        }

        $status = $response->getStatusCode();

        if ($this->isMissing($status) && ! VisitedAddress::isLostPage($path)) {
            return;
        }

        // The page failed because the database is away. Asking for it again would hold this process for a second wait.
        if ($this->lostItsDatabase($response)) {
            return;
        }

        $share = VisitLimit::admit($alwaysKept);

        if ($share === null) {
            return;
        }

        $domain = LoadSiteDomainFromUrlAction::run($request->getSchemeAndHttpHost() . $path)[0] ?? null;

        if (! $domain instanceof SiteDomain || ! Site::query()->excludingPreview()->whereKey($domain->site_id)->exists()) {
            return;
        }

        $visit = [
            'site_id' => $domain->site_id,
            'day' => now()->toDateString(),
            'address' => $this->origin($request, $domain) . $path,
            'status' => $status,
            'milliseconds' => min($milliseconds, self::LONGEST_VISIT),
            'is_stored' => $response->headers->get('X-Frontend-Cache') === 'HIT',
            'weight' => $share * ($alwaysKept ? 1 : VisitSettings::sampleRate()),
        ];

        $this->withShortWait((new PageVisit)->getConnection(), static function () use ($visit): void {
            PageVisit::query()->insert($visit);

            // For a site without a scheduler. Once an hour, and never more than one portion.
            if (Cache::add('capell-diagnostics.page-visits:cleared', true, 3600)) {
                PrunePageVisitsAction::run(onePortion: true);
            }
        });
    }

    /** Only what the site's own routes answer: the admin, the API and an application's own screens have others. */
    private function isPublicPage(Request $request): bool
    {
        $route = $request->route();

        if (! $route instanceof Route || PrivateApplicationRoute::is($route) || $request->attributes->get(HtmlCacheMiddleware::SYNTHETIC_RENDER_ATTRIBUTE) === true) {
            return false;
        }

        if (array_any(self::PERSONAL_PARAMETERS, static fn (string $name): bool => $request->query->has($name))) {
            return false;
        }

        $middleware = $route->gatherMiddleware();

        return in_array('capell-frontend', $middleware, true)
            && ! array_any($middleware, static fn (mixed $name): bool => is_string($name) && preg_match('/^(?:signed|auth)\b|ValidateSignature|Authenticate/', $name) === 1)
            && preg_match('/\{(?:\w*token|signature|hash|\w*code|secret|e?mail|uu?id|ulid|user|invit\w*|voucher|coupon)\??\}/i', $route->uri()) !== 1
            && preg_match(self::PERSONAL_ROUTE, (string) $route->getName()) !== 1;
    }

    private function isPageAnswer(Response $response): bool
    {
        $status = $response->getStatusCode();

        return match (true) {
            $response->isServerError(), $this->isMissing($status), $status === Response::HTTP_NOT_MODIFIED => true,
            $response->isSuccessful() => str_contains(strtolower((string) $response->headers->get('Content-Type')), 'text/html'),
            default => false,
        };
    }

    private function isMissing(int $status): bool
    {
        return $status === Response::HTTP_NOT_FOUND || $status === Response::HTTP_GONE;
    }

    private function lostItsDatabase(Response $response): bool
    {
        $exception = $response->exception ?? null;

        return $exception instanceof Throwable && (new LostConnectionDetector)->causedByLostConnection($exception);
    }

    /** A site may answer for every host. The host is then the application's own, because a visitor can send any name. */
    private function origin(Request $request, SiteDomain $domain): string
    {
        $own = config('app.url');
        $configured = $domain->getRawOriginal('domain');
        $host = is_string($configured) ? $configured : parse_url(is_string($own) ? $own : '', PHP_URL_HOST);
        $port = $request->getPort();
        $standard = $port === null || (int) $port === ($request->isSecure() ? 443 : 80);

        return $request->getScheme() . '://' . $host . ($standard ? '' : ':' . $port);
    }

    /**
     * SQLite locks the whole database, and by default waits a minute for it. The others lock nothing for a new row.
     *
     * @param  Closure(): void  $write
     */
    private function withShortWait(Connection $connection, Closure $write): void
    {
        if ($this->platforms->for($connection)->family() !== DatabaseFamily::Sqlite) {
            $write();

            return;
        }

        $configured = $connection->scalar(LockWaitStatements::SQLITE_READ, useReadPdo: false);
        $wait = is_numeric($configured) ? (int) $configured : self::LONGEST_WAIT;
        $connection->statement(sprintf(LockWaitStatements::SQLITE_SET, min($wait, self::LONGEST_WAIT)));

        try {
            $write();
        } finally {
            $connection->statement(sprintf(LockWaitStatements::SQLITE_SET, $wait));
        }
    }
}
