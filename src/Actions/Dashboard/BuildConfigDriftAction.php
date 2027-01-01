<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\Dashboard;

use Capell\Core\Facades\CapellCore;
use Capell\Diagnostics\Data\Dashboard\ConfigDriftData;
use Capell\Diagnostics\Data\Dashboard\ConfigDriftEntryData;
use Capell\Diagnostics\Support\DiagnosticsSnapshotCache;
use Composer\InstalledVersions;
use Illuminate\Support\Facades\File;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Spatie\LaravelData\DataCollection;
use Throwable;

/**
 * @method static ConfigDriftData run()
 */
class BuildConfigDriftAction
{
    use AsFake;
    use AsObject;

    public function handle(): ConfigDriftData
    {
        return DiagnosticsSnapshotCache::rememberData('config-drift', ConfigDriftData::class, fn (): ConfigDriftData => $this->build());
    }

    /**
     * Returns triples of [shortName, shippedConfigAbsPath, hostConfigAbsPath].
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    protected function configPairs(): array
    {
        $packages = [
            ['core', 'capell-app/core', 'capell.php', 'packages/core'],
            ['admin', 'capell-app/admin', 'capell-admin.php', 'packages/admin'],
            ['frontend', 'capell-app/frontend', 'capell-frontend.php', 'packages/frontend'],
        ];

        $pairs = [];

        foreach ($packages as [$shortName, $packageName, $configFileName, $localPackagePath]) {
            $shippedPath = $this->shippedConfigPath($packageName, $configFileName, $localPackagePath);

            if ($shippedPath === null) {
                continue;
            }

            $pairs[] = [$shortName, $shippedPath, config_path($configFileName)];
        }

        return $pairs;
    }

    private function build(): ConfigDriftData
    {
        $allDrifts = [];
        $packagesChecked = 0;

        foreach ($this->configPairs() as [$packageName, $shippedPath, $hostPath]) {
            if (! File::exists($shippedPath)) {
                continue;
            }

            if (! File::exists($hostPath)) {
                // Host hasn't published this config — skip silently.
                continue;
            }

            /** @var array<string, mixed> $shipped */
            $shipped = require $shippedPath;

            /** @var array<string, mixed> $host */
            $host = require $hostPath;

            $packagesChecked++;

            $drifts = $this->diffArrays($shipped, $host, $packageName);
            $allDrifts = array_merge($allDrifts, $drifts);
        }

        return new ConfigDriftData(
            entries: ConfigDriftEntryData::collect($allDrifts, DataCollection::class),
            totalDriftCount: count($allDrifts),
            packagesChecked: $packagesChecked,
        );
    }

    private function shippedConfigPath(string $packageName, string $configFileName, string $localPackagePath): ?string
    {
        foreach ($this->packagePaths($packageName, $localPackagePath) as $packagePath) {
            $configPath = $packagePath . '/config/' . $configFileName;

            if (File::exists($configPath)) {
                return $configPath;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function packagePaths(string $packageName, string $localPackagePath): array
    {
        $paths = [];

        if (class_exists(InstalledVersions::class) && InstalledVersions::isInstalled($packageName)) {
            $installPath = InstalledVersions::getInstallPath($packageName);

            if (is_string($installPath) && $installPath !== '') {
                $paths[] = $installPath;
            }
        }

        try {
            if (CapellCore::hasPackage($packageName)) {
                $packagePath = CapellCore::getPackage($packageName)->path;

                if (is_string($packagePath) && $packagePath !== '') {
                    $paths[] = $packagePath;
                }
            }
        } catch (Throwable) {
            // Package metadata may not be registered in lightweight test contexts.
        }

        $paths[] = base_path($localPackagePath);
        $paths[] = base_path('vendor/' . $packageName);

        return array_values(array_unique($paths));
    }

    /**
     * Recursively diff two config arrays. Emits drift entries for keys present
     * in one array but absent in the other, except shipped top-level keys the
     * host omits, which the framework's config merge still supplies. Value
     * differences are intentionally ignored — host apps are expected to
     * override values.
     *
     * @param  array<string, mixed>  $shipped
     * @param  array<string, mixed>  $host
     * @return list<ConfigDriftEntryData>
     */
    private function diffArrays(array $shipped, array $host, string $package, string $prefix = ''): array
    {
        $drifts = [];

        // A plain list, such as the addresses a site protects, is a value: a longer or shorter one is the site's choice.
        if ($prefix !== '' && array_is_list($shipped) && array_is_list($host)) {
            return $drifts;
        }

        foreach ($shipped as $key => $shippedValue) {
            $path = $prefix === '' ? $key : sprintf('%s.%s', $prefix, $key);

            if (! array_key_exists($key, $host)) {
                // Laravel merges a package's config under the host file one top-level key at a
                // time, so a host file that lists only the keys it changes still receives every
                // other top-level key. Only a key missing inside an overridden array is lost.
                if ($prefix === '') {
                    continue;
                }

                $drifts[] = new ConfigDriftEntryData(
                    package: $package,
                    keyPath: $path,
                    kind: 'missing',
                    shippedValue: $this->represent($shippedValue),
                    hostValue: null,
                );

                continue;
            }

            if (is_array($shippedValue) && is_array($host[$key])) {
                /** @var array<string, mixed> $shippedNested */
                $shippedNested = $shippedValue;
                /** @var array<string, mixed> $hostNested */
                $hostNested = $host[$key];
                $drifts = array_merge($drifts, $this->diffArrays($shippedNested, $hostNested, $package, $path));
            }
        }

        foreach ($host as $key => $hostValue) {
            $path = $prefix === '' ? $key : sprintf('%s.%s', $prefix, $key);

            if (! array_key_exists($key, $shipped)) {
                $drifts[] = new ConfigDriftEntryData(
                    package: $package,
                    keyPath: $path,
                    kind: 'stale',
                    shippedValue: null,
                    hostValue: $this->represent($hostValue),
                );
            }
        }

        return $drifts;
    }

    private function represent(mixed $value): string
    {
        if ($value === null) {
            return 'null';
        }

        if (is_array($value)) {
            return 'array(' . count($value) . ')';
        }

        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return gettype($value);
    }
}
