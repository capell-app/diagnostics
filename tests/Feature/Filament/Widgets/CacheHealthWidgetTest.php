<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\Core\Models\Site;
use Capell\Diagnostics\Filament\Pages\SystemHealthPage;
use Capell\Diagnostics\Filament\Widgets\Health\CacheHealthFilamentWidget as CacheHealthWidget;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Models\Contracts\FilamentUser;
use Filament\Notifications\Notification;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Gate;

use function Pest\Livewire\livewire;

use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(CreatesAdminUser::class)
    ->group('widget');

beforeEach(function (): void {
    Role::findOrCreate('super_admin');
});

/**
 * @param  Collection<array-key, mixed>  $assignedSiteIds
 */
function createScopedUserForCacheHealthWidgetTest(SupportCollection $assignedSiteIds): Authenticatable
{
    $user = new class extends Authenticatable implements FilamentUser
    {
        /** @use HasFactory<Factory<static>> */
        use HasFactory;

        /** @var list<int> */
        public static array $assignedSiteIds = [];

        protected $table = 'users';

        #[Override]
        public function canAccessPanel(Panel $panel): bool
        {
            return true;
        }

        /** @return SupportCollection<int, int> */
        public function getAssignedSiteIds(): SupportCollection
        {
            return collect(self::$assignedSiteIds);
        }

        /** @param list<string>|string ...$roles */
        public function hasAnyRole(array|string ...$roles): bool
        {
            return $this->hasRole($roles);
        }

        /**
         * Core's UserAccess asks the user through hasRole(), as on a Spatie HasRoles model, which also
         * takes nested lists of role names or models.
         *
         * @param  array<array-key, mixed>|string|Role  $roles
         */
        public function hasRole(array|string|Role $roles, ?string $guard = null): bool
        {
            $names = array_map(
                static fn (mixed $role): mixed => $role instanceof Role ? $role->name : $role,
                Arr::flatten(Arr::wrap($roles)),
            );

            return in_array(config('capell.roles.administrator', 'administrator'), $names, true);
        }

        public function isGlobalAdmin(): bool
        {
            return false;
        }
    };

    $user->forceFill([
        'name' => 'Scoped Cache User',
        'email' => fake()->unique()->safeEmail(),
        'password' => bcrypt('password'),
    ]);
    $user->save();

    $user::$assignedSiteIds = array_values($assignedSiteIds
        ->map(static fn (mixed $siteId): int => (int) $siteId)
        ->all());

    return $user;
}

it('renders for an admin', function (): void {
    Site::factory()->withTranslations()->create();

    $user = $this->createUser();
    $user->assignRole('super_admin');

    $this->actingAs($user);

    livewire(CacheHealthWidget::class)->assertOk();
});

it('limits cache health sites to assigned sites for non-global users', function (): void {
    Gate::before(fn (): bool => true);

    $assignedSite = Site::factory()->withTranslations()->create(['name' => 'Assigned Site']);
    Site::factory()->withTranslations()->create(['name' => 'Other Site']);

    test()->actingAs(createScopedUserForCacheHealthWidgetTest(collect([$assignedSite->getKey()])));

    livewire(CacheHealthWidget::class)
        ->assertOk()
        ->assertSet('selectedSiteId', $assignedSite->getKey())
        ->assertDontSee('Other Site');
});

it('does not warm cache for unassigned sites', function (): void {
    Gate::before(fn (): bool => true);

    $assignedSite = Site::factory()->withTranslations()->create();
    $otherSite = Site::factory()->withTranslations()->create();

    test()->actingAs(createScopedUserForCacheHealthWidgetTest(collect([$assignedSite->getKey()])));

    $widget = new CacheHealthWidget;
    $widget->selectedSiteId = (int) $otherSite->getKey();

    expect($widget->data())->toBeNull();

    $widget->warmCache();

    livewire(CacheHealthWidget::class)
        ->set('selectedSiteId', $otherSite->id)
        ->call('warmCache')
        ->assertSee(__('capell-diagnostics::package.no_site_selected'))
        ->assertNotDispatched('$refresh');
});

it('explains unavailable site warming without reporting a refresh even with HTML Cache installed', function (bool $installed): void {
    CapellCore::forcePackageInstalled('capell-app/html-cache', $installed);
    $site = Site::factory()->withTranslations()->create();

    $user = $this->createUser();
    $user->assignRole('super_admin');

    $this->actingAs($user);

    $component = livewire(CacheHealthWidget::class)
        ->set('selectedSiteId', $site->id)
        ->assertSee(__('capell-diagnostics::package.cache_warming_unavailable'))
        ->assertSeeHtml('aria-describedby="cache-warming-unavailable"')
        ->call('warmCache')
        ->assertNotDispatched('$refresh')
        ->assertNotified(Notification::make('cache-warming-unavailable')
            ->title(__('capell-diagnostics::package.cache_warming_unavailable'))
            ->warning());

    $document = new DOMDocument;
    $document->loadHTML($component->html(), LIBXML_NOERROR | LIBXML_NOWARNING);

    $buttons = new DOMXPath($document)->query('//button[@aria-describedby="cache-warming-unavailable"]');
    throw_unless($buttons instanceof DOMNodeList, RuntimeException::class);
    expect($buttons->length)->toBe(1);
    $button = $buttons->item(0);
    throw_unless($button instanceof DOMElement, RuntimeException::class);
    expect($button->hasAttribute('disabled'))->toBeTrue()
        ->and($button->hasAttribute('wire:click'))->toBeFalse();
})->with([true, false]);

it('renders unavailable warming through the system health route', function (): void {
    Site::factory()->withTranslations()->create();
    $user = $this->createUser();
    $user->assignRole('super_admin');
    $this->actingAs($user);

    $this->get(SystemHealthPage::getUrl(panel: 'admin'))->assertOk();
    livewire(CacheHealthWidget::class)
        ->assertSee(__('capell-diagnostics::package.cache_warming_unavailable'));
});

it('refuses stale warming requests from a denied actor', function (): void {
    Site::factory()->withTranslations()->create();
    $this->actingAs($this->createUser());

    $this->get(SystemHealthPage::getUrl(panel: 'admin'))->assertForbidden();
    expect(function (): void {
        (new CacheHealthWidget)->warmCache();
    })->toThrow(HttpException::class);
});
