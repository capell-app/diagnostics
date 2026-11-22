<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions;

use Capell\Core\Support\Filesystem\AbsolutePath;
use Capell\Diagnostics\Data\InstalledExtensionManifestData;
use Illuminate\Support\Facades\File;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use Spatie\LaravelData\DataCollection;

/**
 * Discovers Capell extensions from Composer's installed metadata and overlays
 * local package manifests by Composer name. The local record wins for manifest
 * content and package path while retaining Composer's installed version.
 *
 * @method static DataCollection<int, InstalledExtensionManifestData> run(?string $customInstalledJsonPath = null, ?string $customLocalPackagesPath = null)
 */
final class DiscoverInstalledExtensionManifestsAction
{
    use AsFake;
    use AsObject;

    /**
     * @return DataCollection<int, InstalledExtensionManifestData>
     */
    public function handle(
        ?string $customInstalledJsonPath = null,
        ?string $customLocalPackagesPath = null,
    ): DataCollection {
        $installedJsonPath = $this->installedJsonPath($customInstalledJsonPath);
        $localPackagesPath = $this->localPackagesPath($customLocalPackagesPath);
        $extensions = $this->composerExtensions($installedJsonPath);

        foreach ($this->localExtensionManifests($localPackagesPath) as $composerName => $localExtension) {
            $installedExtension = $extensions[$composerName] ?? null;

            $extensions[$composerName] = new InstalledExtensionManifestData(
                composerName: $composerName,
                version: $installedExtension->version ?? $localExtension->version,
                packagePath: $localExtension->packagePath,
                manifestPath: $localExtension->manifestPath,
                manifest: $localExtension->manifest,
            );
        }

        ksort($extensions);

        return InstalledExtensionManifestData::collect(array_values($extensions), DataCollection::class);
    }

    /**
     * @return array<string, InstalledExtensionManifestData>
     */
    private function composerExtensions(string $installedJsonPath): array
    {
        if (! File::exists($installedJsonPath)) {
            return [];
        }

        /** @var array{packages?: list<array{name?: mixed, version?: mixed, pretty_version?: mixed, 'install-path'?: mixed, install_path?: mixed}>}|list<array{name?: mixed, version?: mixed, pretty_version?: mixed, 'install-path'?: mixed, install_path?: mixed}>|null $installedData */
        $installedData = json_decode(File::get($installedJsonPath), true);

        if (! is_array($installedData)) {
            return [];
        }

        /** @var list<array{name?: mixed, version?: mixed, pretty_version?: mixed, 'install-path'?: mixed, install_path?: mixed}> $packages */
        $packages = $installedData['packages'] ?? (array_is_list($installedData) ? $installedData : []);
        $extensions = [];

        foreach ($packages as $package) {
            $composerName = $this->trimmedString($package['name'] ?? null);

            if ($composerName === null || ! str_starts_with($composerName, 'capell-app/')) {
                continue;
            }

            $packagePath = $this->resolveInstallPath($package['install-path'] ?? $package['install_path'] ?? null, $installedJsonPath);
            $manifestPath = $packagePath !== null ? $packagePath . '/capell.json' : null;

            $extensions[$composerName] = new InstalledExtensionManifestData(
                composerName: $composerName,
                version: $this->trimmedString($package['pretty_version'] ?? null)
                    ?? $this->trimmedString($package['version'] ?? null)
                    ?? 'unknown',
                packagePath: $packagePath,
                manifestPath: $manifestPath,
                manifest: $manifestPath !== null ? $this->readManifest($manifestPath) : null,
            );
        }

        return $extensions;
    }

    /**
     * @return array<string, InstalledExtensionManifestData>
     */
    private function localExtensionManifests(string $packagesPath): array
    {
        if (! File::isDirectory($packagesPath)) {
            return [];
        }

        $extensions = [];

        foreach (File::directories($packagesPath) as $packagePath) {
            $manifestPath = $packagePath . '/capell.json';
            $manifest = $this->readManifest($manifestPath);
            $composerName = $this->trimmedString($manifest['name'] ?? null);

            if ($composerName === null || ! str_starts_with($composerName, 'capell-app/')) {
                continue;
            }

            $extensions[$composerName] = new InstalledExtensionManifestData(
                composerName: $composerName,
                version: 'dev-local',
                packagePath: $packagePath,
                manifestPath: $manifestPath,
                manifest: $manifest,
            );
        }

        return $extensions;
    }

    private function installedJsonPath(?string $customInstalledJsonPath): string
    {
        $configuredPath = config('capell-diagnostics.health_checks.installed_json_path');

        return $customInstalledJsonPath
            ?? (is_string($configuredPath) && $configuredPath !== '' ? $configuredPath : base_path('vendor/composer/installed.json'));
    }

    private function localPackagesPath(?string $customLocalPackagesPath): string
    {
        $configuredPath = config('capell-diagnostics.health_checks.local_packages_path');

        return $customLocalPackagesPath
            ?? (is_string($configuredPath) && $configuredPath !== '' ? $configuredPath : base_path('packages'));
    }

    private function resolveInstallPath(mixed $installPath, string $installedJsonPath): ?string
    {
        $normalizedPath = $this->trimmedString($installPath);

        if ($normalizedPath === null) {
            return null;
        }

        if (AbsolutePath::is($normalizedPath)) {
            return $normalizedPath;
        }

        return dirname($installedJsonPath) . DIRECTORY_SEPARATOR . $normalizedPath;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readManifest(string $manifestPath): ?array
    {
        if (! File::exists($manifestPath)) {
            return null;
        }

        /** @var array<string, mixed>|null $manifest */
        $manifest = json_decode(File::get($manifestPath), true);

        return is_array($manifest) ? $manifest : null;
    }

    private function trimmedString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
