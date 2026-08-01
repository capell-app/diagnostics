<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Actions\Dashboard;

use Capell\Core\Contracts\Extensions\ChecksExtensionHealth;
use Capell\Diagnostics\Actions\DiscoverInstalledExtensionManifestsAction;
use Capell\Diagnostics\Data\Dashboard\PackageInfoData;
use Capell\Diagnostics\Data\Dashboard\PackagesInstalledData;
use Capell\Diagnostics\Data\InstalledExtensionManifestData;
use Illuminate\Support\Facades\File;
use Lorisleiva\Actions\Concerns\AsFake;
use Lorisleiva\Actions\Concerns\AsObject;
use ReflectionClass;
use Spatie\LaravelData\DataCollection;

/**
 * @phpstan-type KnownPackageMetadata array{short: string, config: ?string, docs: ?string}
 * @phpstan-type PackageMetadata array{short: string, config: ?string, docs: ?string, documentation: ?string, display: ?string, bundle: ?string, health_checks: int, health_checks_declared: int, health_checks_implemented: int, health_checks_stub: int, health_checks_broken: int, install: ?string, doctor: ?string}
 *
 * @method static PackagesInstalledData run()
 */
final class BuildPackagesInstalledAction
{
    use AsFake;
    use AsObject;

    private const string HEALTH_CHECK_METHOD = 'runDiagnostics';

    /**
     * Maps a composer package name to its short handle, config-file name, and docs URL.
     *
     * @var array<string, KnownPackageMetadata>
     */
    private const array KNOWN_PACKAGES = [
        'capell-app/core' => [
            'short' => 'core',
            'config' => 'capell',
            'docs' => 'https://github.com/capell-app/capell/blob/main/packages/core/README.md',
        ],
        'capell-app/admin' => [
            'short' => 'admin',
            'config' => 'capell-admin',
            'docs' => 'https://github.com/capell-app/capell/blob/main/packages/admin/README.md',
        ],
        'capell-app/frontend' => [
            'short' => 'frontend',
            'config' => 'capell-frontend',
            'docs' => 'https://github.com/capell-app/capell/blob/main/packages/frontend/README.md',
        ],
        'capell-app/migration-assistant' => [
            'short' => 'migration-assistant',
            'config' => 'migration-assistant',
            'docs' => 'https://github.com/capell-app/capell/blob/main/packages/migration-assistant/README.md',
        ],
        'capell-app/wordpress-importer' => [
            'short' => 'wordpress-importer',
            'config' => 'wordpress-importer',
            'docs' => 'https://github.com/capell-app/capell-packages/blob/main/packages/wordpress-importer/README.md',
        ],
        'capell-app/capell-layout-builder' => [
            'short' => 'layout-builder',
            'config' => 'capell-layout-builder',
            'docs' => 'https://github.com/capell-app/capell-packages/blob/main/packages/layout-builder/README.md',
        ],
        'capell-app/capell-blog' => [
            'short' => 'blog',
            'config' => 'capell-blog',
            'docs' => 'https://github.com/capell-app/capell-packages/blob/main/packages/blog/README.md',
        ],
        'capell-app/capell-address' => [
            'short' => 'address',
            'config' => 'capell-address',
            'docs' => 'https://github.com/capell-app/capell-packages/blob/main/packages/address/README.md',
        ],
        'capell-app/seo-suite' => [
            'short' => 'seo-suite',
            'config' => 'capell-seo-suite',
            'docs' => 'https://github.com/capell-app/capell-packages/blob/main/packages/seo-suite/README.md',
        ],
        'capell-app/site-discovery' => [
            'short' => 'site-discovery',
            'config' => null,
            'docs' => 'https://github.com/capell-app/capell-packages/blob/main/packages/site-discovery/README.md',
        ],
    ];

    public function __construct(
        private readonly ?string $customInstalledJsonPath = null,
        private readonly ?string $customLocalPackagesPath = null,
    ) {}

    public function handle(): PackagesInstalledData
    {
        $rows = [];
        $extensions = DiscoverInstalledExtensionManifestsAction::run(
            $this->customInstalledJsonPath,
            $this->customLocalPackagesPath,
        );

        foreach ($extensions as $extension) {
            /** @var InstalledExtensionManifestData $extension */
            $meta = $this->packageMetadataFor($extension);
            $configName = $meta['config'];
            $configPath = $configName !== null ? config_path($configName . '.php') : '';

            $rows[] = new PackageInfoData(
                name: $meta['short'],
                composerName: $extension->composerName,
                version: $extension->version,
                configPublished: File::exists($configPath),
                configPath: $configPath,
                docsUrl: $meta['docs'],
                documentationUrl: $meta['documentation'],
                displayName: $meta['display'],
                bundle: $meta['bundle'],
                healthCheckCount: $meta['health_checks'],
                healthCheckDeclaredCount: $meta['health_checks_declared'],
                healthCheckImplementedCount: $meta['health_checks_implemented'],
                healthCheckStubCount: $meta['health_checks_stub'],
                healthCheckBrokenCount: $meta['health_checks_broken'],
                installCommand: $meta['install'],
                doctorCommand: $meta['doctor'],
            );
        }

        usort($rows, static fn (PackageInfoData $left, PackageInfoData $right): int => $left->name <=> $right->name);

        return new PackagesInstalledData(
            packages: PackageInfoData::collect($rows, DataCollection::class),
            healthCheckDeclaredCount: array_sum(array_map(
                static fn (PackageInfoData $package): int => $package->healthCheckDeclaredCount,
                $rows,
            )),
            healthCheckImplementedCount: array_sum(array_map(
                static fn (PackageInfoData $package): int => $package->healthCheckImplementedCount,
                $rows,
            )),
            healthCheckStubCount: array_sum(array_map(
                static fn (PackageInfoData $package): int => $package->healthCheckStubCount,
                $rows,
            )),
            healthCheckBrokenCount: array_sum(array_map(
                static fn (PackageInfoData $package): int => $package->healthCheckBrokenCount,
                $rows,
            )),
        );
    }

    /**
     * @return PackageMetadata
     */
    private function packageMetadataFor(InstalledExtensionManifestData $extension): array
    {
        $knownMetadata = self::KNOWN_PACKAGES[$extension->composerName] ?? null;
        $manifestMetadata = $this->metadataFromManifest($extension);

        return [
            'short' => $manifestMetadata['short']
                ?? $knownMetadata['short']
                ?? str($extension->composerName)->after('capell-app/')->toString(),
            'config' => $manifestMetadata['config'] ?? $knownMetadata['config'] ?? null,
            'docs' => $manifestMetadata['docs'] ?? $knownMetadata['docs'] ?? null,
            'documentation' => $manifestMetadata['documentation'] ?? null,
            'display' => $manifestMetadata['display'] ?? null,
            'bundle' => $manifestMetadata['bundle'] ?? null,
            'health_checks' => $manifestMetadata['health_checks'] ?? 0,
            'health_checks_declared' => $manifestMetadata['health_checks_declared'] ?? 0,
            'health_checks_implemented' => $manifestMetadata['health_checks_implemented'] ?? 0,
            'health_checks_stub' => $manifestMetadata['health_checks_stub'] ?? 0,
            'health_checks_broken' => $manifestMetadata['health_checks_broken'] ?? 0,
            'install' => $manifestMetadata['install'] ?? null,
            'doctor' => $manifestMetadata['doctor'] ?? null,
        ];
    }

    /**
     * @return PackageMetadata|null
     */
    private function metadataFromManifest(InstalledExtensionManifestData $extension): ?array
    {
        $manifest = $extension->manifest;
        $packagePath = $extension->packagePath;

        if ($manifest === null || $packagePath === null) {
            return null;
        }

        $slug = $manifest['slug'] ?? basename($packagePath);

        if (! is_string($slug)) {
            $slug = basename($packagePath);
        }

        return [
            'short' => $slug,
            'config' => $this->configNameFor($packagePath),
            'docs' => 'https://github.com/capell-app/capell-packages/blob/main/packages/' . $slug . '/README.md',
            'documentation' => $this->documentationUrlFor($manifest, $packagePath),
            'display' => is_string($manifest['displayName'] ?? null) ? $manifest['displayName'] : null,
            'bundle' => $this->bundleFor($manifest),
            ...$this->healthCheckCountsFor($manifest),
            'install' => $this->commandFor($manifest, 'install'),
            'doctor' => $this->commandFor($manifest, 'doctor'),
        ];
    }

    /**
     * Resolve the non-technical admin documentation URL, declared in the manifest
     * (`documentationUrl`) or the package's composer.json (`support.docs`).
     *
     * @param  array<string, mixed>  $manifest
     */
    private function documentationUrlFor(array $manifest, string $packagePath): ?string
    {
        $manifestUrl = $this->trimmedString($manifest['documentationUrl'] ?? null);

        if ($manifestUrl !== null) {
            return $manifestUrl;
        }

        $composerPath = $packagePath . '/composer.json';

        if (! File::exists($composerPath)) {
            return null;
        }

        /** @var array<string, mixed>|null $composer */
        $composer = json_decode(File::get($composerPath), true);

        if (! is_array($composer) || ! is_array($composer['support'] ?? null)) {
            return null;
        }

        return $this->trimmedString($composer['support']['docs'] ?? null);
    }

    private function trimmedString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function configNameFor(string $packagePath): ?string
    {
        $configPaths = File::glob($packagePath . '/config/*.php');

        if ($configPaths === []) {
            return null;
        }

        $filename = pathinfo((string) $configPaths[0], PATHINFO_FILENAME);

        return is_string($filename) && $filename !== '' ? $filename : null;
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function bundleFor(array $manifest): ?string
    {
        $product = $manifest['product'] ?? null;

        if (! is_array($product)) {
            return null;
        }

        $bundle = $product['bundle'] ?? null;

        return is_string($bundle) ? $bundle : null;
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function commandFor(array $manifest, string $key): ?string
    {
        $commands = $manifest['commands'] ?? null;

        if (! is_array($commands)) {
            return null;
        }

        $command = $commands[$key] ?? null;

        return is_string($command) && $command !== '' ? $command : null;
    }

    /**
     * @param  array<string, mixed>  $manifest
     * @return array{health_checks: int, health_checks_declared: int, health_checks_implemented: int, health_checks_stub: int, health_checks_broken: int}
     */
    private function healthCheckCountsFor(array $manifest): array
    {
        $healthChecks = $manifest['healthChecks'] ?? null;
        $declared = 0;
        $implemented = 0;
        $stub = 0;
        $broken = 0;

        if (! is_array($healthChecks)) {
            return [
                'health_checks' => 0,
                'health_checks_declared' => 0,
                'health_checks_implemented' => 0,
                'health_checks_stub' => 0,
                'health_checks_broken' => 0,
            ];
        }

        foreach ($healthChecks as $healthCheck) {
            if (! is_array($healthCheck)) {
                continue;
            }

            $declared++;
            $className = $healthCheck['class'] ?? null;

            if (! is_string($className) || $className === '' || ! class_exists($className)) {
                $broken++;

                continue;
            }

            if (! is_subclass_of($className, ChecksExtensionHealth::class)) {
                $broken++;

                continue;
            }

            if ($this->isRunnableHealthCheck($className)) {
                $implemented++;

                continue;
            }

            $stub++;
        }

        return [
            'health_checks' => $declared,
            'health_checks_declared' => $declared,
            'health_checks_implemented' => $implemented,
            'health_checks_stub' => $stub,
            'health_checks_broken' => $broken,
        ];
    }

    /**
     * @param  class-string  $className
     */
    private function isRunnableHealthCheck(string $className): bool
    {
        $reflection = new ReflectionClass($className);

        if (! $reflection->hasMethod(self::HEALTH_CHECK_METHOD)) {
            return false;
        }

        $method = $reflection->getMethod(self::HEALTH_CHECK_METHOD);

        return $method->isPublic() && $method->isStatic();
    }
}
