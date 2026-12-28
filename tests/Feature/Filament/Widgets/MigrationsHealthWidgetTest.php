<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\Core\Support\Permissions\DeveloperTools;
use Capell\Diagnostics\Filament\Widgets\Health\MigrationsHealthFilamentWidget as MigrationsHealthWidget;
use Capell\Tests\Support\Concerns\CreatesAdminUser;

use function Pest\Livewire\livewire;

uses(CreatesAdminUser::class)
    ->group('widget');

it('rejects a person who has developer tools switched on but no permitted role', function (): void {
    $user = $this->createUser([DeveloperTools::COLUMN => true]);

    $this->actingAs($user);

    livewire(MigrationsHealthWidget::class)->assertForbidden();
});

it('renders for a global administrator', function (): void {
    $this->actingAsAdmin();

    livewire(MigrationsHealthWidget::class)->assertOk();
});

it('keeps orphaned migrations closed under their count', function (): void {
    $this->actingAsAdmin();
    CapellCore::partialMock()
        ->shouldReceive('getMigrations')
        ->andReturn(['2026_01_01_000000_create_missing_table']);

    $html = livewire(MigrationsHealthWidget::class)
        ->assertSee(__('capell-diagnostics::package.widget_migrations_health_orphaned'))
        ->assertSee('2026_01_01_000000_create_missing_table')
        ->html();

    preg_match_all('/<details[^>]*>/', $html, $lists);

    expect($lists[0])->toHaveCount(1)
        ->and($lists[0][0])->not->toContain('open');
});
