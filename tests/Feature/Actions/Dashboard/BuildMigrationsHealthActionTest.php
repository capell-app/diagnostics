<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\Diagnostics\Actions\Dashboard\BuildMigrationsHealthAction;

it('finds the migrations of Core and Admin where Composer installed them', function (): void {
    expect(CapellCore::getMigrations())->not->toBeEmpty()
        ->and(BuildMigrationsHealthAction::run()->orphanedRegistrations)->toBe([]);
});

it('reports a registered migration whose file is gone', function (): void {
    CapellCore::partialMock()
        ->shouldReceive('getMigrations')
        ->andReturn(['2026_01_01_000000_create_missing_table']);

    $health = BuildMigrationsHealthAction::run();

    expect($health->orphanedCount)->toBe(1)
        ->and($health->orphanedRegistrations[0]['name'])->toBe('2026_01_01_000000_create_missing_table');
});
