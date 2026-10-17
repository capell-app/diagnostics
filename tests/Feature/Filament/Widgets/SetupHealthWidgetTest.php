<?php

declare(strict_types=1);

use Capell\Core\Models\Blueprint;
use Capell\Core\Models\Language;
use Capell\Core\Models\Site;
use Capell\Core\Models\Theme;
use Capell\Diagnostics\Actions\Dashboard\BuildSetupHealthAction;
use Capell\Diagnostics\Filament\Widgets\Health\SetupHealthFilamentWidget as SetupHealthWidget;
use Capell\Tests\Support\Concerns\CreatesAdminUser;

use function Pest\Livewire\livewire;

use Spatie\Permission\Models\Role;

uses(CreatesAdminUser::class)
    ->group('widget');

beforeEach(function (): void {
    Role::findOrCreate('super_admin');
    $this->adminUser = $this->createUser();
    $this->adminUser->assignRole('super_admin');
    $this->actingAs($this->adminUser);
});

it('renders while checks are incomplete', function (): void {
    livewire(SetupHealthWidget::class)->assertOk();
});

it('displays progress bar with percentage while setup is incomplete', function (): void {
    Language::factory()->create();

    livewire(SetupHealthWidget::class)
        ->assertSee('of')
        ->assertSee('complete');
});

it('shows failing items with fix actions', function (): void {
    livewire(SetupHealthWidget::class)
        ->assertSee('Items to complete:');
});

it('denies direct mounting once all four setup checks are green', function (): void {
    Site::factory()->create();
    Language::factory()->create();
    Blueprint::factory()->create();
    Theme::factory()->create();

    $health = BuildSetupHealthAction::run();
    expect($health->allGreen)->toBeTrue()
        ->and($health->checks)->toHaveCount(4);

    livewire(SetupHealthWidget::class)
        ->assertForbidden()
        ->assertDontSee('4 of 4 complete')
        ->assertDontSee('100%');
});

it('does not expose completed setup through a direct widget request', function (): void {
    Site::factory()->create();
    Language::factory()->create();
    Blueprint::factory()->create();
    Theme::factory()->create();

    livewire(SetupHealthWidget::class)
        ->assertForbidden()
        ->assertDontSee('All setup requirements met!');
});

it('hides items section when all checks pass', function (): void {
    Site::factory()->create();
    Language::factory()->create();
    Blueprint::factory()->create();
    Theme::factory()->create();

    livewire(SetupHealthWidget::class)
        ->assertForbidden()
        ->assertDontSee('Items to complete:');
});

it('auto-hides when every check is green', function (): void {
    Site::factory()->create();
    Language::factory()->create();
    Blueprint::factory()->create();
    Theme::factory()->create();

    expect(SetupHealthWidget::canView())->toBeFalse();
});

it('shows red icon for critical missing items', function (): void {
    livewire(SetupHealthWidget::class)
        ->assertElementExists('.text-red-500');
});
