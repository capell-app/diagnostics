<?php

declare(strict_types=1);

use Capell\Diagnostics\Actions\Dashboard\BuildConfigDriftAction;
use Capell\Diagnostics\Data\Dashboard\ConfigDriftEntryData;
use Composer\InstalledVersions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

// ---------------------------------------------------------------------------
// Helper: subclass that overrides configPairs() to point at temp files.
// ---------------------------------------------------------------------------

/**
 * @param  list<array{0: string, 1: string, 2: string}>  $pairs
 */
function makeDriftAction(array $pairs): BuildConfigDriftAction
{
    return new class($pairs) extends BuildConfigDriftAction
    {
        /** @param list<array{0: string, 1: string, 2: string}> $pairs */
        public function __construct(private readonly array $pairs) {}

        /** @return list<array{0: string, 1: string, 2: string}> */
        protected function configPairs(): array
        {
            return $this->pairs;
        }
    };
}

/**
 * @param  array<array-key, mixed>  $config
 */
function writeTempConfig(array $config): string
{
    $path = temporaryConfigPath('capell_cfg_');
    $written = file_put_contents($path, '<?php return ' . var_export($config, true) . ';');

    throw_if($written === false, RuntimeException::class, sprintf('Unable to write temporary config file [%s].', $path));

    return $path;
}

function temporaryConfigPath(string $prefix): string
{
    return rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $prefix . Str::uuid()->toString() . '.php';
}

// ---------------------------------------------------------------------------
// Tests
// ---------------------------------------------------------------------------

it('dashboard-dashboard_reports no drift when shipped and host configs are identical', function (): void {
    $config = ['timeout' => 30, 'cache' => ['driver' => 'file', 'ttl' => 3600]];
    $shippedPath = writeTempConfig($config);
    $hostPath = writeTempConfig($config);

    try {
        $action = makeDriftAction([['core', $shippedPath, $hostPath]]);
        $result = $action->handle();

        expect($result->totalDriftCount)->toBe(0)
            ->and($result->packagesChecked)->toBe(1);
    } finally {
        @unlink($shippedPath);
        @unlink($hostPath);
    }
});

it('takes a longer or shorter list for the choice of the site, not for drift', function (array $hostPaths): void {
    $shippedPath = writeTempConfig(['auth_paths' => ['login', 'register']]);
    $hostPath = writeTempConfig(['auth_paths' => $hostPaths]);

    try {
        $result = makeDriftAction([['core', $shippedPath, $hostPath]])->handle();

        expect($result->packagesChecked)->toBe(1)
            ->and($result->totalDriftCount)->toBe(0);
    } finally {
        @unlink($shippedPath);
        @unlink($hostPath);
    }
})->with([
    'longer' => [['login', 'register', 'account']],
    'shorter' => [['login']],
    'empty' => [[]],
]);

it('flags a missing key when host lacks a shipped key', function (): void {
    $shipped = ['foo' => ['bar' => ['baz' => 'value']]];
    $host = ['foo' => ['bar' => []]];

    $shippedPath = writeTempConfig($shipped);
    $hostPath = writeTempConfig($host);

    try {
        $action = makeDriftAction([['core', $shippedPath, $hostPath]]);
        $result = $action->handle();

        expect($result->totalDriftCount)->toBe(1);

        $entry = diagnosticsConfigDriftEntry($result->entries->toCollection()->first());
        expect($entry)->not->toBeNull()
            ->and($entry->kind)->toBe('missing')
            ->and($entry->keyPath)->toBe('foo.bar.baz')
            ->and($entry->package)->toBe('core');
    } finally {
        @unlink($shippedPath);
        @unlink($hostPath);
    }
});

it('flags a stale key when host has a key no longer in shipped', function (): void {
    $shipped = ['foo' => ['bar' => []]];
    $host = ['foo' => ['bar' => ['legacy' => 'old']]];

    $shippedPath = writeTempConfig($shipped);
    $hostPath = writeTempConfig($host);

    try {
        $action = makeDriftAction([['core', $shippedPath, $hostPath]]);
        $result = $action->handle();

        expect($result->totalDriftCount)->toBe(1);

        $entry = diagnosticsConfigDriftEntry($result->entries->toCollection()->first());
        expect($entry)->not->toBeNull()
            ->and($entry->kind)->toBe('stale')
            ->and($entry->keyPath)->toBe('foo.bar.legacy')
            ->and($entry->package)->toBe('core');
    } finally {
        @unlink($shippedPath);
        @unlink($hostPath);
    }
});

it('does not flag top-level keys a partial host config leaves to the framework merge', function (): void {
    // A host file that lists only the settings it changes, as Laravel's
    // mergeConfigFrom fills every omitted top-level key from the package.
    $shipped = ['schedule' => ['in_process' => false], 'cache_ttl' => 60, 'security' => ['scan' => true]];
    $host = ['schedule' => ['in_process' => true]];

    $shippedPath = writeTempConfig($shipped);
    $hostPath = writeTempConfig($host);

    try {
        $result = makeDriftAction([['core', $shippedPath, $hostPath]])->handle();

        expect($result->totalDriftCount)->toBe(0)
            ->and($result->packagesChecked)->toBe(1);
    } finally {
        @unlink($shippedPath);
        @unlink($hostPath);
    }
});

it('ignores value differences on matching keys', function (): void {
    $shipped = ['foo' => ['timeout' => 30]];
    $host = ['foo' => ['timeout' => 60]];

    $shippedPath = writeTempConfig($shipped);
    $hostPath = writeTempConfig($host);

    try {
        $action = makeDriftAction([['core', $shippedPath, $hostPath]]);
        $result = $action->handle();

        expect($result->totalDriftCount)->toBe(0);
    } finally {
        @unlink($shippedPath);
        @unlink($hostPath);
    }
});

it('skips packages whose host config is not published', function (): void {
    $shippedPath = writeTempConfig(['key' => 'value']);
    $hostPath = sys_get_temp_dir() . '/capell_nonexistent_' . uniqid() . '.php';

    try {
        $action = makeDriftAction([['core', $shippedPath, $hostPath]]);
        $result = $action->handle();

        expect($result->totalDriftCount)->toBe(0)
            ->and($result->packagesChecked)->toBe(0);
    } finally {
        @unlink($shippedPath);
    }
});

it('detects drift across multiple packages', function (): void {
    $coreShipped = ['debug' => false, 'cache' => ['driver' => 'file', 'newKey' => 'added']];
    $coreHost = ['debug' => false, 'cache' => ['driver' => 'file']];

    $adminShipped = ['driver' => 'file'];
    $adminHost = ['driver' => 'file', 'staleKey' => 'dead'];

    $coreShippedPath = writeTempConfig($coreShipped);
    $coreHostPath = writeTempConfig($coreHost);
    $adminShippedPath = writeTempConfig($adminShipped);
    $adminHostPath = writeTempConfig($adminHost);

    try {
        $action = makeDriftAction([
            ['core', $coreShippedPath, $coreHostPath],
            ['admin', $adminShippedPath, $adminHostPath],
        ]);
        $result = $action->handle();

        expect($result->totalDriftCount)->toBe(2)
            ->and($result->packagesChecked)->toBe(2);

        $entries = $result->entries->toCollection();
        $missingEntry = diagnosticsConfigDriftEntry($entries->first(fn (ConfigDriftEntryData $entry): bool => $entry->kind === 'missing'));
        $staleEntry = diagnosticsConfigDriftEntry($entries->first(fn (ConfigDriftEntryData $entry): bool => $entry->kind === 'stale'));

        expect($missingEntry)->not->toBeNull()
            ->and($missingEntry->package)->toBe('core')
            ->and($missingEntry->keyPath)->toBe('cache.newKey');

        expect($staleEntry)->not->toBeNull()
            ->and($staleEntry->package)->toBe('admin')
            ->and($staleEntry->keyPath)->toBe('staleKey');
    } finally {
        @unlink($coreShippedPath);
        @unlink($coreHostPath);
        @unlink($adminShippedPath);
        @unlink($adminHostPath);
    }
});

it('compares shipped config resolved from composer install paths', function (): void {
    if (! InstalledVersions::isInstalled('capell-app/core')) {
        $this->markTestSkipped('capell-app/core is not installed.');
    }

    $installPath = InstalledVersions::getInstallPath('capell-app/core');

    if (! is_string($installPath)) {
        $this->markTestSkipped('capell-app/core has no install path.');
    }

    $shippedPath = $installPath . '/config/capell.php';
    $hostPath = temporaryConfigPath('capell_host_cfg_');
    File::copy($shippedPath, $hostPath);

    try {
        $action = makeDriftAction([['core', $shippedPath, $hostPath]]);
        $result = $action->handle();

        expect($result->packagesChecked)->toBeGreaterThanOrEqual(1);
    } finally {
        File::delete($hostPath);
    }
});
