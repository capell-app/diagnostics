<?php

declare(strict_types=1);

use Capell\Admin\Filament\Pages\CapellDashboard;
use Capell\Admin\Filament\Resources\Redirects\RedirectResource;
use Capell\Admin\Filament\Widgets\Dashboard\WorkFirst\PersonalDraftsWidget;
use Capell\Admin\Support\Workspace\AdminWorkspacePreferenceStore;
use Capell\Core\Enums\UrlTypeEnum;
use Capell\Core\Models\PageUrl;
use Capell\Core\Models\Site;
use Capell\Diagnostics\Actions\Visits\BuildSiteSpeedSummaryAction;
use Capell\Diagnostics\Actions\Visits\BuildSpeedAndErrorsAction;
use Capell\Diagnostics\Actions\Visits\PreparePageAction;
use Capell\Diagnostics\Data\Visits\VisitedPageData;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Capell\Diagnostics\Filament\Pages\SpeedAndErrorsPage;
use Capell\Diagnostics\Filament\Widgets\Health\SiteSpeedFilamentWidget;
use Capell\Diagnostics\Models\PageVisit;
use Capell\Diagnostics\Support\Visits\SpeedText;
use Capell\HtmlCache\Models\StaleCachedUrl;
use Capell\Tests\Fixtures\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Livewire\livewire;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    Role::findOrCreate('super_admin');
    $this->site = speedSite('one.test');
    $this->other = speedSite('two.test');
});

function speedSite(string $domain): Site
{
    return Site::factory()->withTranslations(siteDomainData: ['domain' => $domain, 'scheme' => 'https', 'path' => null, 'default' => true])->create(['name' => $domain]);
}

function recorded(Site $site, string $path, int $milliseconds, int $rows = 1, int $status = 200, ?int $weight = null, int $daysAgo = 0): void
{
    PageVisit::query()->insert(array_fill(0, $rows, [
        'site_id' => $site->getKey(),
        'day' => now()->subDays($daysAgo)->toDateString(),
        'address' => 'https://' . $site->name . $path,
        'status' => $status,
        'milliseconds' => $milliseconds,
        'is_stored' => false,
        'weight' => $weight ?? ($status >= 500 || $milliseconds >= 2000 ? 1 : 10),
    ]));
}

/** Somebody with the right to the page and to one site only. */
function actingAsSpeedReader(Site $site, User $user): void
{
    config()->set('permission.teams', true);
    $registrar = resolve(PermissionRegistrar::class);
    $registrar->teams = true;
    $registrar->setPermissionsTeamId($site->id);
    Role::findOrCreate('speed_reader', 'web');
    $user->assignRoleForSite($site, 'speed_reader');
    $user->givePermissionTo(Permission::findOrCreate(DiagnosticsPermission::ViewSpeedAndErrorsPage->value, 'web'));

    $registrar->forgetCachedPermissions();
    actingAs($user, 'web');
}

/**
 * @param  list<VisitedPageData>  $pages
 * @return list<string>
 */
function addresses(array $pages): array
{
    return array_map(static fn (VisitedPageData $page): string => $page->address, $pages);
}

it('weighs the visits, because slow ones are always kept and others one in ten', function (): void {
    $this->actingAsAdmin();
    // 200 quick visits, 20 of them kept, and 30 slow ones, all kept. Counting rows would call the slow time usual.
    recorded($this->site, '/', 100, rows: 15);
    recorded($this->site, '/', 400, rows: 5);
    recorded($this->site, '/', 3000, rows: 30);

    $speed = BuildSiteSpeedSummaryAction::run();
    $page = BuildSpeedAndErrorsAction::run()->slow[0];

    // 150 of 230 visits took 100 ms (65 %), 200 of 230 took 400 ms or less (87 %).
    expect($speed->milliseconds)->toBe(400)
        ->and($speed->slowPages)->toBe(1)
        ->and($speed->days[now()->toDateString()])->toBe(400)
        ->and($page->usualMilliseconds)->toBe(100)
        ->and($page->longestMilliseconds)->toBe(3000)
        ->and($page->times)->toBe(30);
});

it('invents no figure from too few visits', function (): void {
    $this->actingAsAdmin();
    recorded($this->site, '/', 100, rows: 19);

    expect(BuildSiteSpeedSummaryAction::run()->milliseconds)->toBeNull();

    livewire(SiteSpeedFilamentWidget::class)->assertSee(__('capell-diagnostics::speed.too_few'))->assertDontSee('0.1');
});

it('lists slow pages, failed pages and lost addresses, the most frequent first', function (): void {
    $this->actingAsAdmin();
    recorded($this->site, '/often-slow', 2500, rows: 4);
    recorded($this->site, '/seldom-slow', 9000, rows: 2);
    recorded($this->site, '/slow-once', 9000);
    recorded($this->site, '/long-ago', 9000, rows: 9, daysAgo: 7);
    recorded($this->site, '/broken', 50, status: 500);
    recorded($this->site, '/lost', 50, rows: 3, status: 404);
    recorded($this->site, '/mistyped', 50, status: 404);

    $pages = BuildSpeedAndErrorsAction::run();

    expect(addresses($pages->slow))->toBe(['https://one.test/often-slow', 'https://one.test/seldom-slow'])
        ->and(addresses($pages->failed))->toBe(['https://one.test/broken'])
        ->and(addresses($pages->missing))->toBe(['https://one.test/lost'])
        ->and($pages->missing[0]->times)->toBe(30)
        ->and($pages->missing[0]->isExact)->toBeFalse()
        ->and(addresses(BuildSpeedAndErrorsAction::run(30)->slow)[0])->toBe('https://one.test/long-ago');
});

it('drops a missing address once it is forwarded', function (): void {
    $this->actingAsAdmin();
    recorded($this->site, '/lost', 50, rows: 3, status: 404);
    $domain = $this->site->siteDomains()->firstOrFail();

    PageUrl::query()->create(['site_id' => $this->site->id, 'language_id' => $domain->language_id, 'url' => '/lost', 'target_url' => '/', 'type' => UrlTypeEnum::Redirect, 'status_code' => 301, 'is_manual' => true, 'status' => true]);

    expect(BuildSpeedAndErrorsAction::run()->missing)->toBe([]);
});

it('shows only the sites somebody may see, whatever the address of the page says', function (): void {
    recorded($this->site, '/ours', 2500, rows: 25);
    recorded($this->other, '/theirs', 5000, rows: 25);
    actingAsSpeedReader($this->site, $this->createUser());

    livewire(SpeedAndErrorsPage::class)->assertSee('/ours')->assertDontSee('/theirs')->assertDontSee('two.test');
    livewire(SpeedAndErrorsPage::class, ['site' => (string) $this->other->id])->assertDontSee('/ours')->assertDontSee('/theirs');

    expect(BuildSiteSpeedSummaryAction::run()->milliseconds)->toBe(2500)
        ->and(BuildSiteSpeedSummaryAction::run(7, $this->other->id)->recorded)->toBe(0);

    livewire(SiteSpeedFilamentWidget::class)->assertSee('2.5')->assertDontSee('5.0');
});

it('is closed without the right to it', function (): void {
    $this->actingAs($this->createUser());

    expect(SpeedAndErrorsPage::canAccess())->toBeFalse()
        ->and(SiteSpeedFilamentWidget::canView())->toBeFalse()
        ->and(fn () => PreparePageAction::run($this->site->id, 'https://one.test/'))->toThrow(AuthorizationException::class);

    livewire(SpeedAndErrorsPage::class)->assertForbidden();
});

it('stands on a dashboard nobody arranged, for a person with the right to it', function (): void {
    actingAsSpeedReader($this->site, $this->createUser());

    Livewire::test(CapellDashboard::class)->assertSeeLivewire(SiteSpeedFilamentWidget::class); // @phpstan-ignore method.notFound
});

it('stays off the dashboard of a person without the right', function (): void {
    $this->actingAs($this->createUser());

    Livewire::test(CapellDashboard::class)->assertDontSeeLivewire(SiteSpeedFilamentWidget::class); // @phpstan-ignore method.notFound
});

it('leaves a dashboard somebody arranged as it is', function (): void {
    $user = $this->createUser();
    actingAsSpeedReader($this->site, $user);
    resolve(AdminWorkspacePreferenceStore::class)->saveDashboardPreferences($user, true, [PersonalDraftsWidget::class], [], []);
    session()->put('capell.current_site_id', 0);

    Livewire::test(CapellDashboard::class)->assertDontSeeLivewire(SiteSpeedFilamentWidget::class); // @phpstan-ignore method.notFound
});

it('prepares a visited page of an allowed site, and no other address', function (): void {
    Queue::fake();
    config(['capell-html-cache.enabled' => true, 'queue.default' => 'redis']);
    $this->actingAsAdmin();
    recorded($this->site, '/slow', 2500, rows: 2);

    livewire(SpeedAndErrorsPage::class)
        ->assertSee(__('capell-diagnostics::speed.prepare'))
        ->call('prepare', $this->site->id, 'https://one.test/slow')
        ->assertNotified(__('capell-diagnostics::speed.prepare_started'));

    expect(StaleCachedUrl::query()->pluck('url')->all())->toBe(['https://one.test/slow'])
        ->and(fn () => PreparePageAction::run($this->site->id, 'https://elsewhere.test/'))->toThrow(AuthorizationException::class);

    actingAsSpeedReader($this->other, $this->createUser());
    expect(PreparePageAction::isPossible($this->site->id))->toBeFalse()
        ->and(PreparePageAction::isPossible($this->other->id))->toBeFalse()
        ->and(fn () => PreparePageAction::run($this->site->id, 'https://one.test/slow'))->toThrow(AuthorizationException::class);
});

it('offers to prepare a page only where a queue works in the background', function (string $queue, bool $expected): void {
    config(['capell-html-cache.enabled' => true, 'queue.default' => $queue]);
    $this->actingAsAdmin();

    expect(PreparePageAction::isPossible($this->site->id))->toBe($expected);
})->with([['sync', false], ['database', true]]);

it('says so when the queue does not take the page', function (): void {
    config(['capell-html-cache.enabled' => true, 'queue.default' => 'away', 'queue.connections.away.driver' => 'no-such-driver']);
    $this->actingAsAdmin();
    recorded($this->site, '/slow', 2500, rows: 2);

    livewire(SpeedAndErrorsPage::class)
        ->call('prepare', $this->site->id, 'https://one.test/slow')
        ->assertNotified(__('capell-diagnostics::speed.prepare_failed'));
});

it('writes one second in the singular', function (int $milliseconds, string $expected): void {
    expect(SpeedText::duration($milliseconds))->toBe($expected);
})->with([[1000, '1 second'], [1040, '1 second'], [900, '0.9 seconds'], [2000, '2 seconds'], [40, '0.04 seconds']]);

it('leads from a missing address to the form of redirects, filled in', function (): void {
    $this->actingAsAdmin();
    recorded($this->site, '/lost/offer', 50, rows: 3, status: 404);
    $language = $this->site->siteDomains()->firstOrFail()->language_id;

    expect(resolve(SpeedAndErrorsPage::class)->forwardUrl($this->site->id, 'https://one.test/lost/offer'))
        ->toBe(RedirectResource::getUrl('index', ['create_redirect' => 1, 'site_id' => $this->site->id, 'language_id' => $language, 'url' => '/lost/offer']));

    livewire(SpeedAndErrorsPage::class)->assertSee(__('capell-diagnostics::speed.forward'));
});

it('says the same in German, with short help', function (): void {
    $english = require dirname(__DIR__, 3) . '/resources/lang/en/speed.php';
    $german = require dirname(__DIR__, 3) . '/resources/lang/de/speed.php';

    expect(array_keys($german))->toBe(array_keys($english));

    foreach ([...array_values($english), ...array_values($german)] as $text) {
        foreach (explode('|', $text) as $sentence) {
            expect(mb_strlen((string) preg_replace('/^[{\[].*?[}\]] /', '', $sentence)))->toBeLessThanOrEqual(120);
        }
    }
});
