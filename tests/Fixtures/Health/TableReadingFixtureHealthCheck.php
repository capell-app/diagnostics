<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Tests\Fixtures\Health;

use Capell\Core\Contracts\Extensions\ChecksExtensionHealth;
use Capell\Core\Data\Diagnostics\DoctorCheckResultData;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

final class TableReadingFixtureHealthCheck implements ChecksExtensionHealth
{
    public static int $runs = 0;

    public static function compatibleCapellApiVersion(): string
    {
        return '^1.0';
    }

    /**
     * @return Collection<int, DoctorCheckResultData>
     */
    public static function runDiagnostics(): Collection
    {
        self::$runs++;

        return collect(['users', 'sites', 'pages', 'languages', 'users'])
            ->map(static fn (string $table): DoctorCheckResultData => new DoctorCheckResultData(label: $table, passed: Schema::hasTable($table), message: $table))
            ->push(new DoctorCheckResultData(label: 'missing', passed: ! Schema::hasTable('no_such_table'), message: 'missing'));
    }
}
