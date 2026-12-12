<?php

declare(strict_types=1);

use Capell\Core\Support\Permissions\DeveloperTools;
use Capell\Diagnostics\Filament\Widgets\Health\ContentGraphHealthFilamentWidget as ContentGraphHealthWidget;
use Capell\Tests\Support\Concerns\CreatesAdminUser;

use function Pest\Livewire\livewire;

uses(CreatesAdminUser::class)
    ->group('widget');

it('rejects a person who has developer tools switched on but no permitted role', function (): void {
    $user = $this->createUser([DeveloperTools::COLUMN => true]);

    $this->actingAs($user);

    livewire(ContentGraphHealthWidget::class)->assertForbidden();
});

it('renders for a global administrator', function (): void {
    $this->actingAsAdmin();

    livewire(ContentGraphHealthWidget::class)->assertOk();
});
