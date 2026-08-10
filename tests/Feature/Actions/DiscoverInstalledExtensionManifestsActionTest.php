<?php

declare(strict_types=1);

use Capell\Diagnostics\Actions\DiscoverInstalledExtensionManifestsAction;
use Capell\Diagnostics\Data\InstalledExtensionManifestData;
use Illuminate\Support\Facades\File;

it('discovers composer manifests and applies a deduplicated local overlay', function (): void {
    $temporaryRoot = sys_get_temp_dir() . '/capell_extension_discovery_' . uniqid();
    $installedJsonPath = $temporaryRoot . '/vendor/composer/installed.json';
    $installedPackagePath = $temporaryRoot . '/vendor/capell-app/events';
    $localPackagesPath = $temporaryRoot . '/packages';
    $localEventsPath = $localPackagesPath . '/events';
    $localFormsPath = $localPackagesPath . '/forms';

    File::ensureDirectoryExists(dirname($installedJsonPath));
    File::ensureDirectoryExists($installedPackagePath);
    File::ensureDirectoryExists($localEventsPath);
    File::ensureDirectoryExists($localFormsPath);

    File::put($installedJsonPath, json_encode([
        'packages' => [
            [
                'name' => 'capell-app/events',
                'version' => '1.2.3.0',
                'pretty_version' => '1.2.3',
                'install_path' => '../capell-app/events',
            ],
            [
                'name' => 'vendor/ignored',
                'version' => '4.5.6',
            ],
        ],
    ], JSON_THROW_ON_ERROR));
    File::put($installedPackagePath . '/capell.json', json_encode([
        'name' => 'capell-app/events',
        'slug' => 'vendor-events',
    ], JSON_THROW_ON_ERROR));
    File::put($localEventsPath . '/capell.json', json_encode([
        'name' => 'capell-app/events',
        'slug' => 'local-events',
    ], JSON_THROW_ON_ERROR));
    File::put($localFormsPath . '/capell.json', json_encode([
        'name' => 'capell-app/forms',
        'slug' => 'forms',
    ], JSON_THROW_ON_ERROR));

    try {
        $extensions = DiscoverInstalledExtensionManifestsAction::run(
            $installedJsonPath,
            $localPackagesPath,
        )->toCollection()->keyBy('composerName');
        $events = $extensions->get('capell-app/events');
        $forms = $extensions->get('capell-app/forms');

        if (! $events instanceof InstalledExtensionManifestData || ! $forms instanceof InstalledExtensionManifestData) {
            throw new RuntimeException('Expected both fixture extensions to be discovered.');
        }

        expect($extensions)->toHaveCount(2)
            ->and($events->version)->toBe('1.2.3')
            ->and($events->packagePath)->toBe($localEventsPath)
            ->and($events->manifest['slug'] ?? null)->toBe('local-events')
            ->and($forms->version)->toBe('dev-local');
    } finally {
        File::deleteDirectory($temporaryRoot);
    }
});

it('discovers a composer manifest from a Windows absolute install path', function (): void {
    $temporaryRoot = sys_get_temp_dir() . '/capell_extension_discovery_' . uniqid();
    $installedJsonPath = $temporaryRoot . '/vendor/composer/installed.json';
    $windowsPackagePath = 'C:\\capell\\events';
    $originalWorkingDirectory = getcwd();

    File::ensureDirectoryExists($temporaryRoot);
    File::ensureDirectoryExists(dirname($installedJsonPath));
    File::ensureDirectoryExists($temporaryRoot . '/' . $windowsPackagePath);
    File::put($temporaryRoot . '/' . $windowsPackagePath . '/capell.json', json_encode([
        'name' => 'capell-app/events',
        'slug' => 'events',
    ], JSON_THROW_ON_ERROR));
    File::put($installedJsonPath, json_encode([
        'packages' => [
            [
                'name' => 'capell-app/events',
                'version' => '1.2.3.0',
                'pretty_version' => '1.2.3',
                'install_path' => $windowsPackagePath,
            ],
        ],
    ], JSON_THROW_ON_ERROR));

    try {
        throw_unless(is_string($originalWorkingDirectory), RuntimeException::class, 'Expected a working directory.');
        chdir($temporaryRoot);

        $extensions = DiscoverInstalledExtensionManifestsAction::run(
            $installedJsonPath,
            $temporaryRoot . '/missing-packages-directory',
        )->toCollection();
        $events = $extensions->first();

        throw_unless($events instanceof InstalledExtensionManifestData, RuntimeException::class, 'Expected Windows-path extension manifest.');

        expect($extensions)->toHaveCount(1)
            ->and($events->version)->toBe('1.2.3')
            ->and($events->packagePath)->toBe($windowsPackagePath)
            ->and($events->manifest['slug'] ?? null)->toBe('events');
    } finally {
        if (is_string($originalWorkingDirectory)) {
            chdir($originalWorkingDirectory);
        }

        File::deleteDirectory($temporaryRoot);
    }
});
