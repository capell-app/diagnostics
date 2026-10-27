<?php

declare(strict_types=1);

use Capell\Diagnostics\Data\InfrastructureStatusData;
use Capell\Diagnostics\Support\DiagnosticsSnapshotCache;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

it('reuses a snapshot until its configured lifetime expires', function (mixed $ttl, int $seconds): void {
    config(['capell-diagnostics.expensive_scan_cache_ttl_seconds' => $ttl]);
    $this->freezeTime();
    $calls = 0;
    $scan = function () use (&$calls): int {
        return ++$calls;
    };

    expect(DiagnosticsSnapshotCache::remember('expiry', $scan))->toBe(1);
    $this->travel($seconds - 1)->seconds();
    expect(DiagnosticsSnapshotCache::remember('expiry', $scan))->toBe(1);
    $this->travel(1)->seconds();
    expect(DiagnosticsSnapshotCache::remember('expiry', $scan))->toBe(2)
        ->and($calls)->toBe(2);
})->with([
    'integer seconds' => [2, 2],
    'numeric string' => ['2', 2],
    'minimum lifetime' => [0, 1],
    'invalid configuration' => ['invalid', 300],
]);

it('rehydrates cached report data without repeating the scan', function (): void {
    $report = new InfrastructureStatusData('queue', 'Queue', 'ok', 'Ready');
    $calls = 0;
    $scan = function () use (&$calls, $report): InfrastructureStatusData {
        $calls++;

        return $report;
    };

    expect(DiagnosticsSnapshotCache::rememberData('report', InfrastructureStatusData::class, $scan))->toBe($report);
    $cached = DiagnosticsSnapshotCache::rememberData('report', InfrastructureStatusData::class, $scan);

    expect($cached)->not->toBe($report)
        ->and($cached->toArray())->toBe($report->toArray())
        ->and($calls)->toBe(1)
        ->and(Cache::tags(['diagnostics'])->get('capell-diagnostics:snapshot:v2:report'))->toBe([
            'generation' => Cache::get('capell-diagnostics:snapshot-generation'),
            'value' => $report->toArray(),
        ]);
});

it('replaces corrupt cached report data with a fresh typed snapshot', function (mixed $payload): void {
    DiagnosticsSnapshotCache::remember('initialise', fn (): string => 'ready');
    Cache::tags(['diagnostics'])->put('capell-diagnostics:snapshot:v2:corrupt-report', [
        'generation' => Cache::get('capell-diagnostics:snapshot-generation'),
        'value' => $payload,
    ], 300);
    $report = new InfrastructureStatusData('queue', 'Queue', 'warning', 'Worker unavailable');
    $calls = 0;
    $scan = function () use (&$calls, $report): InfrastructureStatusData {
        $calls++;

        return $report;
    };

    expect(DiagnosticsSnapshotCache::rememberData('corrupt-report', InfrastructureStatusData::class, $scan))->toBe($report)
        ->and(DiagnosticsSnapshotCache::rememberData('corrupt-report', InfrastructureStatusData::class, $scan)->toArray())->toBe($report->toArray())
        ->and($calls)->toBe(1);
})->with([
    'legacy scalar' => ['old report'],
    'missing required fields' => [['status' => 'ok']],
]);

it('replaces an invalid report list rather than returning a partial snapshot', function (array $payload): void {
    DiagnosticsSnapshotCache::remember('initialise', fn (): string => 'ready');
    Cache::tags(['diagnostics'])->put('capell-diagnostics:snapshot:v2:report-list', [
        'generation' => Cache::get('capell-diagnostics:snapshot-generation'),
        'value' => $payload,
    ], 300);
    $report = new InfrastructureStatusData('queue', 'Queue', 'ok', 'Ready');
    $calls = 0;
    $scan = function () use (&$calls, $report): array {
        $calls++;

        return [$report];
    };

    expect(DiagnosticsSnapshotCache::rememberDataList('report-list', InfrastructureStatusData::class, $scan))->toBe([$report]);
    $cached = DiagnosticsSnapshotCache::rememberDataList('report-list', InfrastructureStatusData::class, $scan);

    expect($cached)->toHaveCount(1)
        ->and($cached[0]->toArray())->toBe($report->toArray())
        ->and($calls)->toBe(1)
        ->and(Cache::tags(['diagnostics'])->get('capell-diagnostics:snapshot:v2:report-list'))->toBe([
            'generation' => Cache::get('capell-diagnostics:snapshot-generation'),
            'value' => [$report->toArray()],
        ]);
})->with([
    'non-array item after valid item' => [[['key' => 'old', 'label' => 'Old', 'status' => 'ok', 'detail' => 'Old'], 'invalid']],
    'item with missing required fields' => [[['status' => 'ok']]],
]);

it('caches reports on stores which do not support tags', function (): void {
    $directory = sys_get_temp_dir() . '/diagnostics-snapshot-' . uniqid();
    config([
        'cache.default' => 'diagnostics-file',
        'cache.stores.diagnostics-file' => ['driver' => 'file', 'path' => $directory],
    ]);
    $report = new InfrastructureStatusData('queue', 'Queue', 'ok', 'Ready');
    $calls = 0;
    $scan = function () use (&$calls, $report): InfrastructureStatusData {
        $calls++;

        return $report;
    };

    try {
        DiagnosticsSnapshotCache::rememberData('file-report', InfrastructureStatusData::class, $scan);
        $cached = DiagnosticsSnapshotCache::rememberData('file-report', InfrastructureStatusData::class, $scan);

        expect($cached->toArray())->toBe($report->toArray())
            ->and($calls)->toBe(1)
            ->and(Cache::store()->get('capell-diagnostics:snapshot:v2:file-report'))->toBe([
                'generation' => Cache::get('capell-diagnostics:snapshot-generation'),
                'value' => $report->toArray(),
            ]);
    } finally {
        File::deleteDirectory($directory);
    }
});

it('flushes diagnostics snapshots while preserving unrelated cached values', function (): void {
    Cache::put('unrelated', 'keep');
    DiagnosticsSnapshotCache::remember('flush-report', fn (): string => 'old');

    DiagnosticsSnapshotCache::flush();

    expect(DiagnosticsSnapshotCache::remember('flush-report', fn (): string => 'new'))->toBe('new')
        ->and(Cache::get('unrelated'))->toBe('keep');
});

it('invalidates every snapshot format repeatedly without clearing unrelated values', function (string $driver): void {
    $directory = sys_get_temp_dir() . '/diagnostics-invalidation-' . uniqid();
    $table = 'diagnostics_snapshot_test_cache';

    if ($driver === 'database') {
        Schema::create($table, function (Blueprint $blueprint): void {
            $blueprint->string('key')->primary();
            $blueprint->text('value');
            $blueprint->integer('expiration');
        });
        Schema::create($table . '_locks', function (Blueprint $blueprint): void {
            $blueprint->string('key')->primary();
            $blueprint->string('owner');
            $blueprint->integer('expiration');
        });
    }

    config([
        'cache.default' => 'diagnostics-invalidation',
        'cache.stores.diagnostics-invalidation' => [
            'driver' => $driver,
            'path' => $directory,
            'table' => $table,
            'lock_table' => $table . '_locks',
        ],
    ]);
    Cache::put('unrelated', 'keep');
    Cache::put('capell-diagnostics:unrelated', 'also keep');
    $calls = 0;
    $status = 'old';
    $scan = function () use (&$calls, &$status): InfrastructureStatusData {
        $calls++;

        return new InfrastructureStatusData('queue', 'Queue', $status, 'Fixture report');
    };
    $snapshots = function () use (&$calls, &$status, $scan): array {
        $scalar = DiagnosticsSnapshotCache::remember('scalar', function () use (&$calls, &$status): string {
            $calls++;

            return $status;
        });
        $report = DiagnosticsSnapshotCache::rememberData('report', InfrastructureStatusData::class, $scan);
        $reports = DiagnosticsSnapshotCache::rememberDataList('reports', InfrastructureStatusData::class, fn (): array => [$scan()]);

        return [$scalar, $report->status, $reports[0]->status];
    };

    try {
        expect($snapshots())->toBe(['old', 'old', 'old'])
            ->and($snapshots())->toBe(['old', 'old', 'old'])
            ->and($calls)->toBe(3);

        foreach (['new', 'newer'] as $index => $status) {
            DiagnosticsSnapshotCache::flush();

            expect($snapshots())->toBe([$status, $status, $status])
                ->and($snapshots())->toBe([$status, $status, $status])
                ->and($calls)->toBe(($index + 2) * 3)
                ->and(Cache::get('unrelated'))->toBe('keep')
                ->and(Cache::get('capell-diagnostics:unrelated'))->toBe('also keep');
        }
    } finally {
        File::deleteDirectory($directory);

        if ($driver === 'database') {
            Schema::drop($table);
            Schema::drop($table . '_locks');
        }
    }
})->with([
    'tagged array store' => ['array'],
    'tagless database store' => ['database'],
    'tagless file store' => ['file'],
]);

it('keeps an in-flight tagless scan from replacing a snapshot written after invalidation', function (): void {
    $directory = sys_get_temp_dir() . '/diagnostics-in-flight-' . uniqid();
    config([
        'cache.default' => 'diagnostics-in-flight',
        'cache.stores.diagnostics-in-flight' => ['driver' => 'file', 'path' => $directory],
    ]);

    try {
        $stale = DiagnosticsSnapshotCache::remember('report', function (): string {
            DiagnosticsSnapshotCache::flush();
            DiagnosticsSnapshotCache::remember('report', fn (): string => 'new');

            return 'old';
        });

        expect($stale)->toBe('old')
            ->and(DiagnosticsSnapshotCache::remember('report', fn (): string => 'unexpected scan'))->toBe('new');
    } finally {
        File::deleteDirectory($directory);
    }
});
