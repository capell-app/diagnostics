<?php

declare(strict_types=1);

use Capell\Diagnostics\Models\DiagnosticsHealthSnapshot;
use Capell\Diagnostics\Tests\Fixtures\Health\FailingFixtureHealthCheck;
use Capell\Diagnostics\Tests\Fixtures\Health\PassingFixtureHealthCheck;
use Capell\Diagnostics\Tests\Fixtures\Health\StubFixtureHealthCheck;
use Capell\Diagnostics\Tests\Fixtures\Health\ThrowingFixtureHealthCheck;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Symfony\Component\Console\Command\Command as SymfonyCommand;

it('requires a single health export format', function (): void {
    $this->artisan('capell:diagnostics:health', [
        '--json' => true,
        '--csv' => true,
    ])
        ->expectsOutputToContain((string) __('capell-diagnostics::package.health_command_single_export_format'))
        ->assertExitCode(SymfonyCommand::FAILURE);
});

it('allows stubbed health checks outside strict mode', function (): void {
    $packagesPath = commandHealthChecksPackagesPath([
        ['key' => 'fixture.stub', 'label' => 'Stub', 'class' => StubFixtureHealthCheck::class, 'severity' => 'warning'],
    ]);

    config(['capell-diagnostics.health_checks.local_packages_path' => $packagesPath]);

    try {
        $this->artisan('capell:diagnostics:health')
            ->expectsOutputToContain('1 stub')
            ->assertExitCode(SymfonyCommand::SUCCESS);
    } finally {
        File::deleteDirectory($packagesPath);
    }
});

it('fails strict mode when declared health checks are stubbed', function (): void {
    $packagesPath = commandHealthChecksPackagesPath([
        ['key' => 'fixture.passing', 'label' => 'Passing', 'class' => PassingFixtureHealthCheck::class, 'severity' => 'warning'],
        ['key' => 'fixture.stub', 'label' => 'Stub', 'class' => StubFixtureHealthCheck::class, 'severity' => 'warning'],
    ]);

    config(['capell-diagnostics.health_checks.local_packages_path' => $packagesPath]);

    try {
        $this->artisan('capell:diagnostics:health', ['--strict' => true])
            ->expectsOutputToContain('1 stub')
            ->assertExitCode(SymfonyCommand::FAILURE);
    } finally {
        File::deleteDirectory($packagesPath);
    }
});

it('emits strict json with a failing exit code and succeeds after the extension is repaired', function (): void {
    $packagesPath = commandHealthChecksPackagesPath([
        ['key' => 'fixture.health', 'label' => 'Health', 'class' => FailingFixtureHealthCheck::class, 'severity' => 'critical'],
    ]);
    $installedJsonPath = dirname($packagesPath) . '/missing-installed.json';

    config([
        'capell-diagnostics.health_checks.installed_json_path' => $installedJsonPath,
        'capell-diagnostics.health_checks.local_packages_path' => $packagesPath,
    ]);

    try {
        $failingExitCode = Artisan::call('capell:diagnostics:health', [
            '--strict' => true,
            '--json' => true,
        ]);
        /** @var array{status: string, failed: int, checks: list<array{package: string, passed: bool|null}>} $failingPayload */
        $failingPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        expect($failingExitCode)->toBe(SymfonyCommand::FAILURE)
            ->and($failingPayload['status'])->toBe('critical')
            ->and($failingPayload['failed'])->toBe(1)
            ->and($failingPayload['checks'][0]['package'])->toBe('capell-app/fixture-package')
            ->and($failingPayload['checks'][0]['passed'])->toBeFalse();

        writeCommandHealthChecksManifest($packagesPath, [
            ['key' => 'fixture.health', 'label' => 'Health', 'class' => PassingFixtureHealthCheck::class, 'severity' => 'critical'],
        ]);

        $repairedExitCode = Artisan::call('capell:diagnostics:health', [
            '--strict' => true,
            '--json' => true,
        ]);
        /** @var array{status: string, failed: int, passed: int} $repairedPayload */
        $repairedPayload = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        expect($repairedExitCode)->toBe(SymfonyCommand::SUCCESS)
            ->and($repairedPayload['status'])->toBe('healthy')
            ->and($repairedPayload['failed'])->toBe(0)
            ->and($repairedPayload['passed'])->toBe(1);
    } finally {
        File::deleteDirectory($packagesPath);
    }
});

/**
 * @param  list<array{key: string, label: string, class: string, severity: string}>  $healthChecks
 */
function commandHealthChecksPackagesPath(array $healthChecks): string
{
    $packagesPath = sys_get_temp_dir() . '/capell_command_health_checks_' . uniqid();
    writeCommandHealthChecksManifest($packagesPath, $healthChecks);

    return $packagesPath;
}

/**
 * @param  list<array{key: string, label: string, class: string, severity: string}>  $healthChecks
 */
function writeCommandHealthChecksManifest(string $packagesPath, array $healthChecks): void
{
    $packagePath = $packagesPath . '/fixture-package';
    File::ensureDirectoryExists($packagePath);
    File::put($packagePath . '/capell.json', json_encode([
        'name' => 'capell-app/fixture-package',
        'slug' => 'fixture-package',
        'healthChecks' => $healthChecks,
    ], JSON_THROW_ON_ERROR));
}

it('redacts exception details from exported and persisted health results', function (string $format): void {
    Exceptions::fake();
    $packagesPath = commandHealthChecksPackagesPath([
        ['key' => 'fixture.throws', 'label' => 'Throwing health check', 'class' => ThrowingFixtureHealthCheck::class, 'severity' => 'critical'],
    ]);
    config([
        'capell-diagnostics.health_checks.installed_json_path' => $packagesPath . '/missing-installed.json',
        'capell-diagnostics.health_checks.local_packages_path' => $packagesPath,
    ]);

    try {
        $exitCode = Artisan::call('capell:diagnostics:health', [$format => true]);
        $output = $format === '--json'
            ? json_encode(json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)
            : Artisan::output();
        $snapshot = DiagnosticsHealthSnapshot::query()->latest('id')->firstOrFail();

        expect($exitCode)->toBe(SymfonyCommand::FAILURE)
            ->and($output)->not->toContain('/private/capell/credentials.php')
            ->not->toContain('test-private-token')
            ->and($snapshot->failed_count)->toBe(1)
            ->and(json_encode($snapshot->checks, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES))->not->toContain('/private/capell/credentials.php')
            ->not->toContain('test-private-token');
        Exceptions::assertReported(fn (RuntimeException $exception): bool => str_contains($exception->getMessage(), 'test-private-token'));
    } finally {
        File::deleteDirectory($packagesPath);
    }
})->with(['JSON' => '--json', 'CSV' => '--csv']);
