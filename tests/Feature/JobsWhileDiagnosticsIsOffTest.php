<?php

declare(strict_types=1);

use Capell\Core\Facades\CapellCore;
use Capell\Diagnostics\Providers\DiagnosticsServiceProvider;
use Croustibat\FilamentJobsMonitor\QueueMonitorProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

beforeEach(function (): void {
    expect(app()->providerIsLoaded(QueueMonitorProvider::class))->toBeTrue();
});

it('runs queued jobs when the package is only downloaded and its table was never made', function (): void {
    CapellCore::markPackageUninstalled(DiagnosticsServiceProvider::$packageName);
    Schema::drop('queue_monitors');

    Queue::connection('sync')->push(static fn (): bool => Cache::put('job-ran', true));

    expect(Cache::get('job-ran'))->toBeTrue();
});

it('records no job while Diagnostics is off, and records them while it is on', function (): void {
    Queue::connection('sync')->push(static fn (): null => null);
    expect(DB::table('queue_monitors')->count())->toBe(1);

    CapellCore::markPackageDisabled(DiagnosticsServiceProvider::$packageName);
    Queue::connection('sync')->push(static fn (): null => null);

    expect(DB::table('queue_monitors')->count())->toBe(1);
});
