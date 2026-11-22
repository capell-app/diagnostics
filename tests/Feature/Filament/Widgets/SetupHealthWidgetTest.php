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

it('shows incomplete setup checks and highlights critical missing items', function (): void {
    livewire(SetupHealthWidget::class)
        ->assertOk()
        ->assertSee('Items to complete:')
        ->assertElementExists('.text-red-500');
});

it('displays progress while setup is incomplete', function (): void {
    Language::factory()->create();

    livewire(SetupHealthWidget::class)
        ->assertSee('1 of 4 complete')
        ->assertSee('25%');
});

it('denies direct mounting once all four setup checks are green', function (): void {
    Site::factory()->create();
    Language::factory()->create();
    Blueprint::factory()->create();
    Theme::factory()->create();

    $health = BuildSetupHealthAction::run();
    expect($health->allGreen)->toBeTrue()
        ->and($health->checks)->toHaveCount(4);

    expect(SetupHealthWidget::canView())->toBeFalse();

    livewire(SetupHealthWidget::class)
        ->assertForbidden()
        ->assertDontSee('4 of 4 complete')
        ->assertDontSee('100%')
        ->assertDontSee('All setup requirements met!')
        ->assertDontSee('Items to complete:');
});
