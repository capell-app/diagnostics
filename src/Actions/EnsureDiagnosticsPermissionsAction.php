<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions;

use Capell\Core\Enums\Install\InstallMode;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Spatie\Permission\Models\Permission;

final class EnsureDiagnosticsPermissionsAction
{
    use AsFake;
    use AsObject;

    public function handle(?string $guardName = null): void
    {
        // Inside an application's own panel the role tables are the application's, and Capell never writes to them.
        if (InstallMode::isEmbedded()) {
            return;
        }

        $guard = $guardName ?? config('auth.defaults.guard', 'web');

        // This runs on every request of a signed-in person, so a site that has the permissions is left alone:
        // one query, and the cached permissions stay. Creating one clears that cache by itself.
        $existing = Permission::query()
            ->where('guard_name', $guard)
            ->whereIn('name', DiagnosticsPermission::names())
            ->pluck('name')
            ->all();

        foreach (DiagnosticsPermission::names() as $name) {
            if (in_array($name, $existing, true)) {
                continue;
            }

            Permission::query()->firstOrCreate([
                'name' => $name,
                'guard_name' => $guard,
            ]);
        }
    }
}
