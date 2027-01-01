<?php

declare(strict_types=1);

use Capell\Core\Models\Page;
use Capell\Core\Models\Site;
use Capell\Diagnostics\Actions\Visits\RecordPageVisitAction;
use Capell\Diagnostics\Models\PageVisit;
use Capell\Diagnostics\Support\Visits\VisitedAddress;
use Capell\Diagnostics\Support\Visits\VisitLimit;
use Capell\Diagnostics\Support\Visits\VisitMeter;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Database\Connection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Lottery;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\call;

use Symfony\Component\HttpFoundation\Response;

beforeEach(function (): void {
    // A test process is a command, and only a process that serves pages is timed.
    resolve(VisitMeter::class)->listen(resolve(Dispatcher::class));
    Lottery::alwaysWin();
    Cache::flush();
    $this->site = Site::factory()->withTranslations(siteDomainData: ['domain' => 'localhost', 'scheme' => 'http', 'path' => null, 'default' => true])->create();
});

afterEach(fn () => Lottery::determineResultNormally());

/**
 * A page of the site without everything that draws one.
 *
 * @param  list<string>  $middleware
 */
function visitablePage(string $path, ?Closure $answer = null, array $middleware = []): void
{
    Route::middlewareGroup('capell-frontend', []);
    Route::get($path, $answer ?? static fn (): ResponseFactory|\Illuminate\Http\Response => response('<p>Page</p>'))->middleware(['capell-frontend', ...$middleware]);
}

/**
 * @param  array<string, string>  $server
 * @return TestResponse<Response>
 */
function openPage(string $address, float $seconds = 0.3, array $server = []): TestResponse
{
    return call('GET', 'http://localhost' . $address, server: [...$server, 'REQUEST_TIME_FLOAT' => microtime(true) - $seconds]);
}

it('records a real page with its address, its answer and its time, and nothing about the visitor', function (): void {
    Page::factory()->site($this->site)->published()->withTranslations(slug: 'opening-hours')->create(['name' => 'Opening hours']);

    openPage('/opening-hours?email=mara%40example.test', server: [
        'REMOTE_ADDR' => '203.0.113.77',
        'HTTP_USER_AGENT' => 'PrivateBrowser/7',
        'HTTP_REFERER' => 'https://elsewhere.test/private-referrer',
    ])->assertOk();

    $visit = PageVisit::query()->sole();

    expect($visit->address)->toBe('http://localhost/opening-hours')
        ->and($visit->site_id)->toBe($this->site->getKey())
        ->and($visit->status)->toBe(200)
        ->and($visit->milliseconds)->toBeGreaterThanOrEqual(300)
        ->and((int) $visit->weight)->toBe(10)
        ->and(Schema::getColumnListing($visit->getTable()))->toEqualCanonicalizing(['id', 'site_id', 'day', 'address', 'status', 'milliseconds', 'is_stored', 'weight'])
        ->and(json_encode($visit->getAttributes(), JSON_THROW_ON_ERROR))->not->toContain('mara')->not->toContain('203.0.113')->not->toContain('Private')->not->toContain('referrer');
});

it('leaves out addresses that could name a person or open something', function (string $path): void {
    expect(VisitedAddress::isRecordable($path))->toBeFalse();
})->with([
    '/account/mara%40example.test',
    '/reset-password/abc',
    '/newsletter/unsubscribe/42',
    '/orders/1234567890',
    '/share/f47ac10b-58cc-4372-a567-0e02b2c3d479',
    '/d/9f86d081884c7d659a2feaa0c55ad015',
    '/d/eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0',
    '/d/Kq7dZp2LxVb9TnR4wYc8',
    '/d/a1b2c3d4e5f6g7',
    '/passwort-zuruecksetzen/Ab3dE9xYz12',
    '/passwort-zur%C3%BCcksetzen/abc',
    '/kennwort-vergessen/abc',
    '/konto/bestaetigen/abc',
    '/newsletter/abmelden/42',
    '/einladung/mara',
    '/gutschein/AB12CD34',
    '/voucher/welcome',
    '/s/x7Kp2q',
    '/r/AB12CD',
    '/account/mara%2540example.test',
    '/account/mara%252540example.test',
    '/' . str_repeat('long-', 120),
]);

it('keeps ordinary addresses, long German words and dates included', function (string $path): void {
    expect(VisitedAddress::isRecordable($path))->toBeTrue();
})->with([
    '/',
    '/blog/2026/12/31/ten-tips-for-2027',
    '/leistungen/Rechtsschutzversicherungsgesellschaften',
    '/%C3%BCber-uns',
    '/share',
    '/passwort-zuruecksetzen',
    '/gutscheine',
    '/produkte/iphone15',
    '/a4-papier',
    '/covid19',
    '/a-very-long-title-about-web-performance-in-2026-part-2-of-3',
]);

it('leaves out signed, preview, admin and redirecting answers', function (string $address): void {
    visitablePage('/public');
    visitablePage('/members', middleware: ['auth.basic']);
    visitablePage('/moved', static fn (): RedirectResponse => redirect('/public'));
    visitablePage('/feed', static fn (): ResponseFactory|\Illuminate\Http\Response => response('{}', headers: ['Content-Type' => 'application/json']));
    Route::get('/own-screen', static fn (): string => 'an application screen');

    openPage($address, 3);

    expect(PageVisit::query()->count())->toBe(0);
})->with(['/public?signature=abc', '/public?__theme_preview=abc', '/public?token=abc', '/moved', '/feed', '/own-screen', '/members']);

it('records lost pages and not what scanners try', function (): void {
    foreach (['/old-offer', '/wp-login.php', '/.env', '/shop/.git/config', '/backup.zip', '/favicon.ico'] as $path) {
        visitablePage($path, static fn (): ResponseFactory|\Illuminate\Http\Response => response('Not found', 404));
        openPage($path);
    }

    expect(PageVisit::query()->pluck('address')->all())->toBe(['http://localhost/old-offer']);
});

it('keeps every error and every slow visit, and one in ten of the others', function (): void {
    Lottery::alwaysLose();
    visitablePage('/page');
    visitablePage('/broken', static fn (): ResponseFactory|\Illuminate\Http\Response => response('Error', 500));

    openPage('/page');
    openPage('/page', 2.5);
    openPage('/broken');

    expect(PageVisit::query()->orderBy('id')->get(['status', 'weight'])->map(static fn (PageVisit $visit): array => [(int) $visit->status, (int) $visit->weight])->all())
        ->toBe([[200, 1], [500, 1]]);
});

it('writes no more than the limit in a minute, and lets the kept visits stand for the others', function (): void {
    config(['capell-diagnostics.page_visits.per_minute' => 32]);
    visitablePage('/broken', static fn (): ResponseFactory|\Illuminate\Http\Response => response('Error', 500));

    foreach (range(1, 60) as $visit) {
        openPage('/broken');
    }

    expect(PageVisit::query()->count())->toBeLessThanOrEqual(16)
        ->and((int) PageVisit::query()->sum('weight'))->toBeGreaterThanOrEqual(45)->toBeLessThanOrEqual(60);

    $kept = array_filter(array_map(static fn (int $number): ?int => VisitLimit::shareOf($number, 16), range(1, 100_000)));

    expect($kept)->toHaveCount(16)->and(array_sum(array_slice($kept, 0, 8)))->toBe(2 * (1 + 2 + 4 + 8));
});

it('asks the database nothing before the answer is sent', function (): void {
    visitablePage('/page');
    $before = null;
    Event::listen(RequestHandled::class, static function () use (&$before): void {
        $before = count(DB::getQueryLog());
    });
    DB::enableQueryLog();

    openPage('/page', 3)->assertOk();

    expect($before)->toBe(0)
        ->and(count(DB::getQueryLog()))->toBeGreaterThan(0)
        ->and(PageVisit::query()->count())->toBe(1);
});

it('gives the visitor the page when the recording fails', function (string $fault): void {
    $refused = false;
    visitablePage('/page', static function () use ($fault, &$refused): ResponseFactory|Illuminate\Http\Response {
        match ($fault) {
            // Dropping the table would end the test's own transaction on MySQL.
            'no table' => DB::connection()->beforeExecuting(static function (string $query, array $bindings, Connection $connection) use (&$refused): void {
                if (str_starts_with($query, 'insert into') && str_contains($query, (new PageVisit)->getTable())) {
                    $refused = true;

                    throw new QueryException((string) $connection->getName(), $query, $bindings, new PDOException('No such table'));
                }
            }),
            'anything else' => app()->bind(RecordPageVisitAction::class, static fn () => throw new RuntimeException('Recording failed.')),
            default => throw new InvalidArgumentException($fault),
        };

        return response('<p>Page</p>');
    });

    openPage('/page', 3)->assertOk()->assertSee('Page');
    expect($refused)->toBe($fault === 'no table')->and(PageVisit::query()->count())->toBe(0);
})->with(['no table', 'anything else']);

it('leaves no cache entry behind for each minute', function (): void {
    $keys = [];
    Event::listen(KeyWritten::class, static function (KeyWritten $event) use (&$keys): void {
        $keys[$event->key] = true;
    });

    foreach (range(1, 200) as $minute) {
        $this->travel(1)->minutes();
        expect(VisitLimit::admit(false))->toBe(1)->and(VisitLimit::admit(true))->toBe(1);
    }

    $visits = array_filter(array_keys($keys), static fn (string $key): bool => str_contains($key, 'page-visits'));
    expect($visits)->not->toBeEmpty()->and(count($visits))->toBeLessThanOrEqual(30);
});

it('writes no more than the limit in a day, and keeps room for errors', function (): void {
    config(['capell-diagnostics.page_visits.per_minute' => 1000, 'capell-diagnostics.page_visits.per_day' => 20]);

    $admit = static fn (bool $alwaysKept): int => count(array_filter(array_map(static fn (): ?int => VisitLimit::admit($alwaysKept), range(1, 30))));

    // The first, the second of the next two, the fourth of the next four and the eighth of the next eight.
    expect($admit(false))->toBe(4)->and($admit(true))->toBe(4);

    $this->travel(5)->minutes();
    expect($admit(false))->toBe(1);

    $this->travel(1)->days();
    expect($admit(false))->toBe(4);

    $kept = array_filter(array_map(static fn (int $number): ?int => VisitLimit::shareOf($number, 2500, 12), range(1, 1_000_000)));
    expect(count($kept))->toBeLessThanOrEqual(2500)->and(array_sum($kept))->toBeGreaterThan(800_000);
});

it('removes old visits without a scheduler, after the answer', function (): void {
    visitablePage('/page');
    foreach (['/old' => 31, '/kept' => 30] as $path => $daysAgo) {
        PageVisit::query()->insert(['site_id' => $this->site->id, 'day' => now()->subDays($daysAgo)->toDateString(), 'address' => 'http://localhost' . $path, 'status' => 200, 'milliseconds' => 5, 'is_stored' => false, 'weight' => 1]);
    }

    $deletedBefore = null;
    $deleted = 0;
    DB::listen(static function (QueryExecuted $query) use (&$deleted): void {
        $deleted += str_starts_with($query->sql, 'delete') ? 1 : 0;
    });
    Event::listen(RequestHandled::class, static function () use (&$deletedBefore, &$deleted): void {
        $deletedBefore = $deleted;
    });

    openPage('/page')->assertOk();

    expect($deletedBefore)->toBe(0)
        ->and(PageVisit::query()->orderBy('id')->pluck('address')->all())->toBe(['http://localhost/kept', 'http://localhost/page']);
});

it('leaves out a page whose route is for one person, whatever its address says', function (string $name): void {
    visitablePage('/willkommen/mara');
    collect(Route::getRoutes()->getRoutes())->firstWhere('uri', 'willkommen/mara')?->name($name);

    openPage('/willkommen/mara', 3)->assertOk();

    expect(PageVisit::query()->count())->toBe($name === 'pages.show' ? 1 : 0);
})->with(['password.reset', 'verification.verify', 'shop.invitation.accept', 'newsletter.unsubscribe', 'pages.show']);

it('records nothing when it is switched off', function (): void {
    config(['capell-diagnostics.page_visits.enabled' => false]);
    visitablePage('/page');

    openPage('/page', 3)->assertOk();

    expect(PageVisit::query()->count())->toBe(0);
});

it('does not take the host from the visitor on a site that answers for every host', function (): void {
    config(['app.url' => 'http://our-own.test']);
    $this->site->siteDomains()->update(['domain' => null]);
    visitablePage('/page');

    call('GET', 'http://evil.test/page', server: ['REQUEST_TIME_FLOAT' => microtime(true) - 3]);

    expect(PageVisit::query()->pluck('address')->all())->toBe(['http://our-own.test/page']);
});

it('removes visits after thirty days with the daily clean-up', function (): void {
    foreach ([0, 29, 30, 31, 90] as $age) {
        PageVisit::query()->create(['site_id' => 1, 'day' => now()->subDays($age)->toDateString(), 'address' => 'http://localhost/' . $age, 'status' => 200, 'milliseconds' => 5, 'is_stored' => false, 'weight' => 10]);
    }

    $this->artisan('capell:diagnostics:prune')->assertSuccessful();

    expect(PageVisit::query()->orderBy('id')->pluck('address')->all())->toBe(['http://localhost/0', 'http://localhost/29', 'http://localhost/30']);
});
