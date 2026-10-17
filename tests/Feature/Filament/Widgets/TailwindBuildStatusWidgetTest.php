<?php

declare(strict_types=1);

use Capell\Core\Models\Site;
use Capell\Diagnostics\Filament\Widgets\Health\TailwindBuildStatusFilamentWidget as TailwindBuildStatusWidget;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\File;

use function Pest\Livewire\livewire;

use Spatie\Permission\Models\Role;

uses(CreatesAdminUser::class)
    ->group('widget');

beforeEach(function (): void {
    Role::findOrCreate(config('capell.roles.developer', 'developer'));
});

it('rejects a developer outside the permitted widget roles', function (): void {
    $user = $this->createUser();
    $user->assignRole(config('capell.roles.developer', 'developer'));

    $this->actingAs($user);

    livewire(TailwindBuildStatusWidget::class)->assertForbidden();
});

it('renders successfully on repeated calls for a global administrator', function (): void {
    $this->actingAsAdmin();

    livewire(TailwindBuildStatusWidget::class)->assertOk();
    livewire(TailwindBuildStatusWidget::class)->assertOk();
});

it('renders the last build timestamp for a populated site row', function (): void {
    $this->actingAsAdmin();
    $this->travelTo(CarbonImmutable::parse('2026-10-12 09:00:00', 'UTC'));
    $site = Site::factory()->createOne(['name' => 'Workshop site']);
    $outputPath = public_path('capell/tailwind/' . $site->id . '/output.css');
    $sourcePath = storage_path('capell/tailwind/' . $site->id . '/classes.txt');
    File::partialMock();
    File::shouldReceive('exists')->with($outputPath)->andReturnTrue();
    File::shouldReceive('exists')->with($sourcePath)->andReturnFalse();
    File::shouldReceive('lastModified')->with($outputPath)->andReturn(now()->subMinute()->getTimestamp());

    livewire(TailwindBuildStatusWidget::class)
        ->assertSuccessful()
        ->assertSee('Workshop site')
        ->assertSee('1 minute ago');
});
