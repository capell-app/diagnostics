<?php

declare(strict_types=1);

use Capell\Diagnostics\Actions\InspectPackageOwnershipAction;
use Capell\Diagnostics\Data\PackageOwnershipCandidateData;
use Capell\Diagnostics\Tests\Fixtures\PackageOwnershipProbeController;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;

it('identifies package ownership for config files and database tables', function (): void {
    $temporaryRoot = sys_get_temp_dir() . '/capell_package_ownership_' . uniqid();
    $packagesPath = $temporaryRoot . '/packages';
    $packagePath = $packagesPath . '/catalog-demo';

    File::ensureDirectoryExists($packagePath . '/config');
    File::ensureDirectoryExists($packagePath . '/database/migrations');

    File::put($packagePath . '/config/capell-catalog-demo.php', '<?php return [];');
    File::put($packagePath . '/capell.json', json_encode([
        'name' => 'capell-app/catalog-demo',
        'slug' => 'catalog-demo',
        'displayName' => 'Catalog Demo',
        'namespace' => 'Capell\\CatalogDemo',
        'database' => [
            'requiredTables' => ['demo_records'],
        ],
    ], JSON_THROW_ON_ERROR));
    File::put($packagePath . '/database/migrations/2026_05_31_000001_create_demo_records_table.php', <<<'PHP'
<?php

declare(strict_types=1);

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class {
    public function up(): void
    {
        Schema::create('demo_records', function (Blueprint $table): void {
            $table->id();
        });
    }
};
PHP);

    try {
        $action = new InspectPackageOwnershipAction(customPackagesPath: $packagesPath);

        $configResult = runBoundAction(InspectPackageOwnershipAction::class, $action, 'config', 'capell-catalog-demo.php');
        $configCandidate = $configResult->candidates->toCollection()->first();
        $tableResult = runBoundAction(InspectPackageOwnershipAction::class, $action, 'table', 'demo_records');
        $tableCandidates = $tableResult->candidates->toCollection();

        throw_unless($configCandidate instanceof PackageOwnershipCandidateData, RuntimeException::class, 'Expected config ownership candidate to be present.');

        expect($configResult->foundCount)->toBe(1)
            ->and($configCandidate->composerName)->toBe('capell-app/catalog-demo')
            ->and($configCandidate->source)->toBe('config')
            ->and($configCandidate->evidence)->toBe('config/capell-catalog-demo.php')
            ->and($tableResult->foundCount)->toBe(2)
            ->and($tableCandidates->pluck('source')->all())->toBe(['manifest', 'migration'])
            ->and($tableCandidates->pluck('evidence')->all())->toBe([
                'capell.json database.requiredTables',
                'database/migrations/2026_05_31_000001_create_demo_records_table.php',
            ]);
    } finally {
        File::deleteDirectory($temporaryRoot);
    }
});

it('identifies package ownership for runtime routes by controller namespace', function (): void {
    $temporaryRoot = sys_get_temp_dir() . '/capell_package_ownership_' . uniqid();
    $packagesPath = $temporaryRoot . '/packages';
    $packagePath = $packagesPath . '/diagnostics-fixture';

    File::ensureDirectoryExists($packagePath);
    File::put($packagePath . '/capell.json', json_encode([
        'name' => 'capell-app/diagnostics-fixture',
        'slug' => 'diagnostics-fixture',
        'displayName' => 'Diagnostics Fixture',
        'namespace' => 'Capell\\Diagnostics\\Tests\\Fixtures',
    ], JSON_THROW_ON_ERROR));

    Route::get('/diagnostics-owner-probe', PackageOwnershipProbeController::class)
        ->name('diagnostics.owner.probe');

    try {
        $result = runBoundAction(InspectPackageOwnershipAction::class, new InspectPackageOwnershipAction(customPackagesPath: $packagesPath), 'route', 'diagnostics.owner.probe');
        $candidate = $result->candidates->toCollection()->first();

        throw_unless($candidate instanceof PackageOwnershipCandidateData, RuntimeException::class, 'Expected route ownership candidate to be present.');

        expect($result->foundCount)->toBe(1)
            ->and($candidate->composerName)->toBe('capell-app/diagnostics-fixture')
            ->and($candidate->source)->toBe('route')
            ->and($candidate->evidence)->toContain('name: diagnostics.owner.probe')
            ->and($candidate->evidence)->toContain('uri: diagnostics-owner-probe')
            ->and($candidate->evidence)->toContain(PackageOwnershipProbeController::class);
    } finally {
        File::deleteDirectory($temporaryRoot);
    }
});

it('discovers installed capell packages from composer metadata', function (string $installPathKey): void {
    $temporaryRoot = sys_get_temp_dir() . '/capell_package_ownership_' . uniqid();
    $packagePath = $temporaryRoot . '/packages/installed-demo';
    $installedJsonPath = $temporaryRoot . '/vendor/composer/installed.json';

    File::ensureDirectoryExists($packagePath);
    File::ensureDirectoryExists(dirname($installedJsonPath));
    File::put($packagePath . '/composer.json', json_encode([
        'name' => 'capell-app/installed-demo',
        'autoload' => [
            'psr-4' => [
                'Capell\\Diagnostics\\Tests\\Fixtures\\' => 'src/',
                'Capell\\Diagnostics\\Tests\\Fixtures\\Database\\Factories\\' => 'database/factories/',
            ],
        ],
    ], JSON_THROW_ON_ERROR));
    File::put($installedJsonPath, json_encode([
        'packages' => [
            ['name' => 'vendor/ignored', 'install_path' => '../../ignored'],
            ['name' => 'capell-app/installed-demo', $installPathKey => '../../packages/installed-demo'],
        ],
    ], JSON_THROW_ON_ERROR));

    Route::get('/installed-owner-probe', PackageOwnershipProbeController::class);

    try {
        $action = new InspectPackageOwnershipAction(
            customPackagesPath: $temporaryRoot . '/missing-packages-directory',
            customInstalledJsonPath: $installedJsonPath,
        );

        $result = runBoundAction(InspectPackageOwnershipAction::class, $action, 'route', '/installed-owner-probe');
        $candidate = $result->candidates->toCollection()->first();

        throw_unless($candidate instanceof PackageOwnershipCandidateData, RuntimeException::class, 'Expected installed package ownership candidate.');

        expect($result->foundCount)->toBe(1)
            ->and($candidate->composerName)->toBe('capell-app/installed-demo')
            ->and($candidate->slug)->toBe('installed-demo')
            ->and($candidate->source)->toBe('route')
            ->and($candidate->evidence)->toContain('uri: installed-owner-probe')
            ->and($candidate->evidence)->toContain(PackageOwnershipProbeController::class);
    } finally {
        File::deleteDirectory($temporaryRoot);
    }
})->with([
    'Composer 2 installed.json' => 'install-path',
    'legacy underscore metadata' => 'install_path',
]);

it('identifies package ownership when Composer reports a Windows absolute install path', function (): void {
    $temporaryRoot = sys_get_temp_dir() . '/capell_package_ownership_' . uniqid();
    $installedJsonPath = $temporaryRoot . '/vendor/composer/installed.json';
    $windowsPackagePath = 'C:\\capell\\installed-demo';
    $originalWorkingDirectory = getcwd();

    File::ensureDirectoryExists($temporaryRoot);
    File::ensureDirectoryExists(dirname($installedJsonPath));
    File::ensureDirectoryExists($temporaryRoot . '/' . $windowsPackagePath);
    File::put($temporaryRoot . '/' . $windowsPackagePath . '/capell.json', json_encode([
        'name' => 'capell-app/installed-demo',
        'slug' => 'installed-demo',
        'namespace' => 'Capell\\Diagnostics\\Tests\\Fixtures',
    ], JSON_THROW_ON_ERROR));
    File::put($installedJsonPath, json_encode([
        'packages' => [
            ['name' => 'capell-app/installed-demo', 'install_path' => $windowsPackagePath],
        ],
    ], JSON_THROW_ON_ERROR));

    Route::get('/windows-owner-probe', PackageOwnershipProbeController::class);

    try {
        throw_unless(is_string($originalWorkingDirectory), RuntimeException::class, 'Expected a working directory.');
        chdir($temporaryRoot);

        $action = new InspectPackageOwnershipAction(
            customPackagesPath: $temporaryRoot . '/missing-packages-directory',
            customInstalledJsonPath: $installedJsonPath,
        );
        $result = runBoundAction(InspectPackageOwnershipAction::class, $action, 'route', '/windows-owner-probe');
        $candidate = $result->candidates->toCollection()->first();

        throw_unless($candidate instanceof PackageOwnershipCandidateData, RuntimeException::class, 'Expected Windows-path ownership candidate.');

        expect($result->foundCount)->toBe(1)
            ->and($candidate->composerName)->toBe('capell-app/installed-demo')
            ->and($candidate->packagePath)->toBe($windowsPackagePath);
    } finally {
        if (is_string($originalWorkingDirectory)) {
            chdir($originalWorkingDirectory);
        }

        File::deleteDirectory($temporaryRoot);
    }
});

it('rejects unknown ownership inspection kinds', function (): void {
    expect(fn (): mixed => InspectPackageOwnershipAction::run('asset', 'capell'))
        ->toThrow(InvalidArgumentException::class, 'Ownership inspection kind must be config, route, or table.');
});
