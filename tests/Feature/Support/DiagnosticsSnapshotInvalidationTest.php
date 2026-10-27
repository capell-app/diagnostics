<?php

declare(strict_types=1);

use Capell\Diagnostics\Data\InfrastructureStatusData;
use Capell\Diagnostics\Support\DiagnosticsSnapshotCache;
use Illuminate\Cache\LuaScripts;
use Illuminate\Cache\RedisStore;
use Illuminate\Contracts\Redis\Factory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Redis\Connections\PredisConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

/** @param Closure(): string $scan */
function diagnosticsInvalidationSnapshot(string $format, Closure $scan): string
{
    $report = fn (): InfrastructureStatusData => new InfrastructureStatusData('queue', 'Queue', $scan(), 'Fixture report');

    return match ($format) {
        'scalar' => DiagnosticsSnapshotCache::remember($format, $scan),
        'data' => DiagnosticsSnapshotCache::rememberData($format, InfrastructureStatusData::class, $report)->status,
        'list' => DiagnosticsSnapshotCache::rememberDataList($format, InfrastructureStatusData::class, fn (): array => [$report()])[0]->status,
        default => throw new InvalidArgumentException('Unknown snapshot format.'),
    };
}

beforeEach(function (): void {
    $this->snapshotDirectory = sys_get_temp_dir() . '/diagnostics-reclamation-' . uniqid();
    Schema::create('snapshot_cache', function (Blueprint $table): void {
        $table->string('key')->primary();
        $table->text('value');
        $table->integer('expiration');
    });
    Schema::create('snapshot_cache_locks', function (Blueprint $table): void {
        $table->string('key')->primary();
        $table->string('owner');
        $table->integer('expiration');
    });
    config(['capell-diagnostics.expensive_scan_cache_ttl_seconds' => 5]);
    $this->freezeTime();
});

afterEach(function (): void {
    File::deleteDirectory($this->snapshotDirectory);
    Schema::drop('snapshot_cache_locks');
    Schema::drop('snapshot_cache');
});

function diagnosticsInvalidationStore(string $driver, string $directory): void
{
    if ($driver === 'redis') {
        diagnosticsInvalidationRedisStore();

        return;
    }

    config([
        'cache.default' => 'snapshot-regression',
        'cache.stores.snapshot-regression' => [
            'driver' => $driver,
            'path' => $directory,
            'table' => 'snapshot_cache',
            'lock_table' => 'snapshot_cache_locks',
        ],
    ]);
}

// Only the Redis transport is doubled: Laravel owns tagging, serialisation and locks.
function diagnosticsInvalidationRedisStore(): void
{
    /** @var array<string, string> $values */
    $values = [];
    /** @var array<string, array<string, int>> $entries */
    $entries = [];
    $connection = Mockery::mock(PredisConnection::class);
    $client = Mockery::mock();
    $client->shouldReceive('getOptions')->andReturn((object) ['prefix' => '']);
    $connection->shouldReceive('client')->andReturn($client);
    $connection->shouldReceive('get')->andReturnUsing(function (string $key) use (&$values): ?string {
        return $values[$key] ?? null;
    });
    $connection->shouldReceive('del')->andReturnUsing(function (string $key) use (&$values): int {
        $exists = isset($values[$key]);
        unset($values[$key]);

        return $exists ? 1 : 0;
    });
    $connection->shouldReceive('set')->andReturnUsing(function (string $key, string $value, mixed ...$options) use (&$values): bool {
        if (in_array('NX', $options, true) && isset($values[$key])) {
            return false;
        }

        $values[$key] = $value;

        return true;
    });
    $connection->shouldReceive('setex')->andReturnUsing(function (string $key, int $seconds, string $value) use (&$values): bool {
        $values[$key] = $value;

        return true;
    });
    $connection->shouldReceive('zadd')->andReturnUsing(function (string $tag, int $score, string $key) use (&$entries): int {
        $entries[$tag][$key] = $score;

        return 1;
    });
    $connection->shouldReceive('zscan')->andReturnUsing(function (string $tag) use (&$entries): array {
        return ['0', $entries[$tag] ?? []];
    });
    $connection->shouldReceive('eval')->andReturnUsing(function (string $script, int $keyCount, string ...$arguments) use (&$values, &$entries): int {
        if ($script === LuaScripts::releaseLock()) {
            if (($values[$arguments[0]] ?? null) !== $arguments[1]) {
                return 0;
            }

            unset($values[$arguments[0]]);

            return 1;
        }

        // Native RedisTaggedCache::flush deletes only registered entries.
        $prefix = $arguments[$keyCount];
        foreach (array_slice($arguments, 0, $keyCount) as $key) {
            unset($values[$key]);
            foreach (array_slice($arguments, $keyCount + 1) as $tag) {
                unset($entries[$tag][substr($key, strlen($prefix))]);
            }
        }

        return 1;
    });
    $factory = Mockery::mock(Factory::class);
    $factory->shouldReceive('connection')->andReturn($connection);
    Cache::extend('snapshot-redis', fn () => Cache::repository(new RedisStore($factory, 'snapshot:')));
    config([
        'cache.default' => 'snapshot-regression',
        'cache.stores.snapshot-regression' => ['driver' => 'snapshot-redis'],
    ]);
}

it('does not resurrect flushed snapshots after losing the generation key', function (string $driver, string $format): void {
    diagnosticsInvalidationStore($driver, $this->snapshotDirectory);
    Cache::put('unrelated', 'keep');
    expect(diagnosticsInvalidationSnapshot($format, fn (): string => 'old'))->toBe('old');
    DiagnosticsSnapshotCache::flush();
    expect(diagnosticsInvalidationSnapshot($format, fn (): string => 'new'))->toBe('new');
    Cache::forget('capell-diagnostics:snapshot-generation');

    expect(diagnosticsInvalidationSnapshot($format, fn (): string => 'recomputed'))->toBe('recomputed')
        ->and(diagnosticsInvalidationSnapshot($format, fn (): string => 'unexpected'))->toBe('recomputed')
        ->and(Cache::get('unrelated'))->toBe('keep');
})->with(['database', 'file', 'redis'])->with(['scalar', 'data', 'list']);

it('fences interrupted scans across flushes and generation loss', function (string $driver, string $format, bool $loseGeneration): void {
    diagnosticsInvalidationStore($driver, $this->snapshotDirectory);
    $stale = diagnosticsInvalidationSnapshot($format, function () use ($format, $loseGeneration): string {
        DiagnosticsSnapshotCache::flush();

        if ($loseGeneration) {
            Cache::forget('capell-diagnostics:snapshot-generation');
        }

        expect(diagnosticsInvalidationSnapshot($format, fn (): string => 'new'))->toBe('new');

        return 'old';
    });

    expect($stale)->toBe('old')
        ->and(diagnosticsInvalidationSnapshot($format, fn (): string => 'unexpected'))->toBe('new');
})->with(['database', 'file', 'array', 'redis'])->with(['scalar', 'data', 'list'])->with([false, true]);

it('honours native diagnostics tag invalidation including interrupted scans', function (string $driver, string $format, bool $interrupted): void {
    diagnosticsInvalidationStore($driver, $this->snapshotDirectory);

    Cache::put('unrelated', 'keep');
    $stale = diagnosticsInvalidationSnapshot($format, function () use ($format, $interrupted): string {
        if ($interrupted) {
            Cache::tags(['diagnostics'])->flush();
            diagnosticsInvalidationSnapshot($format, fn (): string => 'new');
        }

        return 'old';
    });

    if (! $interrupted) {
        Cache::tags(['diagnostics'])->flush();
    }

    expect($stale)->toBe('old')
        ->and(diagnosticsInvalidationSnapshot($format, fn (): string => 'new'))->toBe('new')
        ->and(diagnosticsInvalidationSnapshot($format, fn (): string => 'unexpected'))->toBe('new')
        ->and(Cache::get('unrelated'))->toBe('keep');
})->with(['array', 'redis'])->with(['scalar', 'data', 'list'])->with([false, true]);

it('bounds physical snapshot storage over repeated flush and expiry cycles', function (string $driver, bool $interrupted): void {
    diagnosticsInvalidationStore($driver, $this->snapshotDirectory);
    Cache::put('unrelated', 'keep');
    Cache::put('capell-diagnostics:unrelated', 'also keep');

    for ($cycle = 0; $cycle < 20; $cycle++) {
        DiagnosticsSnapshotCache::flush();

        foreach (['scalar', 'data', 'list'] as $format) {
            $value = diagnosticsInvalidationSnapshot($format, function () use ($format, $interrupted, $cycle): string {
                if ($interrupted) {
                    DiagnosticsSnapshotCache::flush();
                    diagnosticsInvalidationSnapshot($format, fn (): string => (string) $cycle);
                }

                return $interrupted ? 'late' : (string) $cycle;
            });
            expect($value)->toBe($interrupted ? 'late' : (string) $cycle)
                ->and(diagnosticsInvalidationSnapshot($format, fn (): string => 'unexpected'))->toBe((string) $cycle);
        }

        $this->travel(6)->seconds();
    }

    $entries = $driver === 'database' ? DB::table('snapshot_cache')->count() : count(File::allFiles($this->snapshotDirectory));
    expect($entries)->toBeLessThanOrEqual(6)
        ->and(Cache::get('unrelated'))->toBe('keep')
        ->and(Cache::get('capell-diagnostics:unrelated'))->toBe('also keep');
})->with(['database', 'file'])->with([false, true]);
