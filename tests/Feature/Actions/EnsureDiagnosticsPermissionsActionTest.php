<?php

declare(strict_types=1);

use Capell\Diagnostics\Actions\EnsureDiagnosticsPermissionsAction;
use Capell\Diagnostics\Enums\DiagnosticsPermission;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

it('inserts every diagnostics permission enum case', function (): void {
    EnsureDiagnosticsPermissionsAction::run();

    $installed = Permission::query()
        ->whereIn('name', DiagnosticsPermission::names())
        ->pluck('name')
        ->all();

    expect($installed)->toEqualCanonicalizing(DiagnosticsPermission::names());
});

it('is idempotent when invoked repeatedly', function (): void {
    EnsureDiagnosticsPermissionsAction::run();
    EnsureDiagnosticsPermissionsAction::run();

    expect(
        Permission::query()
            ->whereIn('name', DiagnosticsPermission::names())
            ->count(),
    )->toBe(count(DiagnosticsPermission::names()));
});

it('leaves the cached permissions and the database alone once every permission is there', function (): void {
    EnsureDiagnosticsPermissionsAction::run();

    $registrar = resolve(PermissionRegistrar::class);
    $registrar->getPermissions();

    expect($registrar->getCacheRepository()->has($registrar->cacheKey))->toBeTrue();

    DB::enableQueryLog();
    EnsureDiagnosticsPermissionsAction::run();
    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    expect($registrar->getCacheRepository()->has($registrar->cacheKey))->toBeTrue()
        ->and(count($queries))->toBeLessThan(count(DiagnosticsPermission::names()));
});

it('keeps manifest permissions traceable to the enum', function (): void {
    $manifestJson = file_get_contents(dirname(__DIR__, 3) . '/capell.json');

    $manifest = json_decode(
        $manifestJson !== false ? $manifestJson : '{}',
        true,
    );

    expect($manifest['permissions'] ?? [])->toEqualCanonicalizing(DiagnosticsPermission::names());
});
