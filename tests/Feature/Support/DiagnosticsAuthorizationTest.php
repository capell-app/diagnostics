<?php

declare(strict_types=1);

use Capell\Diagnostics\Support\DiagnosticsAuthorization;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Auth\User;

/**
 * @param  list<string>  $roles
 */
function diagnosticsAuthorizationUser(array $roles): User
{
    $user = new class extends User
    {
        /** @var list<string> */
        public array $grantedRoles = [];

        public function hasRole(mixed $role): bool
        {
            return is_string($role) && in_array($role, $this->grantedRoles, true);
        }
    };
    $user->grantedRoles = $roles;

    return $user;
}

it('denies diagnostics permissions to a user without the super admin role or the permission', function (): void {
    $this->actingAs(diagnosticsAuthorizationUser(['editor']));

    expect(DiagnosticsAuthorization::allows('page_QueueHealthPage'))->toBeFalse()
        ->and(fn () => DiagnosticsAuthorization::authorize('page_PermissionAuditPage'))
        ->toThrow(AuthorizationException::class);
});

it('grants diagnostics permissions only to the configured super admin role', function (): void {
    config()->set('capell.roles.super_admin', 'platform_owner');
    config()->set('filament-shield.super_admin.name', 'platform_owner');

    $this->actingAs(diagnosticsAuthorizationUser(['super_admin']));
    expect(DiagnosticsAuthorization::allows('page_QueueHealthPage'))->toBeFalse();

    $this->actingAs(diagnosticsAuthorizationUser(['platform_owner']));
    expect(DiagnosticsAuthorization::allows('page_QueueHealthPage'))->toBeTrue();
});

it('denies guests', function (): void {
    expect(DiagnosticsAuthorization::allows('page_QueueHealthPage'))->toBeFalse();
});
