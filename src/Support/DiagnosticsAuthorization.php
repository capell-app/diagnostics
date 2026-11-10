<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Support;

use Capell\Admin\Support\SiteScope;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

final class DiagnosticsAuthorization
{
    public static function allows(string $permission): bool
    {
        $user = auth()->user();

        if ($user === null) {
            return false;
        }

        if (self::userHasSuperAdminRole()) {
            return true;
        }

        if (Gate::allows($permission)) {
            return true;
        }

        return $user->can($permission) === true;
    }

    public static function authorize(string $permission): void
    {
        throw_unless(self::allows($permission), AuthorizationException::class);
    }

    /**
     * SiteScope::isGlobalActor() is the role check: it resolves the configured
     * super admin role (capell.roles.super_admin) and asks hasRole() outside any
     * site team context. Users without that role never take this shortcut.
     */
    private static function userHasSuperAdminRole(): bool
    {
        $user = auth()->user();

        return $user !== null && SiteScope::isGlobalActor($user);
    }
}
