<?php

declare(strict_types=1);

use Capell\Diagnostics\Filament\Pages\PermissionAuditPage;
use Capell\Tests\Support\Concerns\CreatesAdminUser;
use Livewire\Livewire;

uses(CreatesAdminUser::class);

it('uses an explicit empty state when only system roles remain', function (): void {
    $superAdminRole = config('capell.roles.super_admin', 'super_admin');
    throw_unless(is_int($superAdminRole) || is_string($superAdminRole), RuntimeException::class, 'Expected a scalar super-admin role name.');

    $user = $this->createUserWithRole($superAdminRole);

    $this->actingAs($user);

    $component = Livewire::test(PermissionAuditPage::class)
        ->assertOk()
        ->assertCountTableRecords(0);

    $page = $component->instance();

    throw_unless($page instanceof PermissionAuditPage, RuntimeException::class, 'Expected the PermissionAuditPage component.');

    expect($page->getTable()->getEmptyStateHeading())->toBe('No custom roles found')
        ->and($page->getTable()->getEmptyStateDescription())
        ->toBe('No custom roles are available to review after system roles are excluded.');
});
