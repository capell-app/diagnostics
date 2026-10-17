<?php

declare(strict_types=1);

use Capell\Core\Models\Site;
use Capell\Diagnostics\Filament\Widgets\Health\CacheHealthFilamentWidget as CacheHealthWidget;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Filament\Models\Contracts\FilamentUser;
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

uses(CreatesAdminUser::class)
    ->group('widget');

beforeEach(function (): void {
    Role::findOrCreate('super_admin');
    Role::findOrCreate(config('capell.roles.developer', 'developer'));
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
            return in_array(config('capell.roles.admin', 'admin'), Arr::flatten($roles), true);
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
});

it('refreshes when warmCache is invoked', function (): void {
    $site = Site::factory()->withTranslations()->create();

    $user = $this->createUser();
    $user->assignRole('super_admin');

    $this->actingAs($user);

    livewire(CacheHealthWidget::class)
        ->set('selectedSiteId', $site->id)
        ->call('warmCache')
        ->assertDispatched('$refresh');
});
