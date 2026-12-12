<?php

declare(strict_types=1);

namespace Capell\Diagnostics\Tests\Fixtures;

use Capell\Diagnostics\Models\FailedJob;
use Capell\Diagnostics\Models\PendingQueueJob;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the queue, cache and snapshot tables the diagnostics tests read before the test
 * transaction opens: on MySQL any DDL inside it commits the transaction and leaks rows.
 * Tests that need one of these tables to be missing point the model at another table name.
 */
trait PreparesDiagnosticsFixtureTables
{
    public function beginDatabaseTransaction(): void
    {
        $failedJobs = Schema::connection((new FailedJob)->getConnectionName());
        if (! $failedJobs->hasTable('failed_jobs')) {
            $failedJobs->create('failed_jobs', function (Blueprint $table): void {
                $table->id();
                $table->string('uuid')->unique();
                $table->text('connection');
                $table->text('queue');
                $table->longText('payload');
                $table->longText('exception');
                $table->timestamp('failed_at')->useCurrent();
            });
        }

        $pendingJobs = Schema::connection((new PendingQueueJob)->getConnectionName());
        if (! $pendingJobs->hasTable('jobs')) {
            $pendingJobs->create('jobs', function (Blueprint $table): void {
                $table->id();
                $table->string('queue')->index();
                $table->longText('payload');
                $table->unsignedTinyInteger('attempts');
                $table->unsignedInteger('reserved_at')->nullable();
                $table->unsignedInteger('available_at');
                $table->unsignedInteger('created_at');
            });
        }

        if (! Schema::hasTable('cached_model_urls')) {
            Schema::create('cached_model_urls', function (Blueprint $table): void {
                $table->id();
                $table->string('url', 2048);
                $table->char('url_hash', 64);
                $table->string('path', 2048);
                $table->foreignId('site_id')->nullable();
                $table->foreignId('site_domain_id')->nullable();
                $table->foreignId('language_id')->nullable();
                $table->morphs('cacheable');
                $table->timestamp('cached_at')->nullable();
                $table->timestamp('last_seen_at')->nullable();
                $table->timestamps();
            });
        }

        foreach (['snapshot_cache', 'diagnostics_snapshot_test_cache'] as $cacheTable) {
            if (! Schema::hasTable($cacheTable)) {
                Schema::create($cacheTable, function (Blueprint $table): void {
                    $table->string('key')->primary();
                    $table->text('value');
                    $table->integer('expiration');
                });
            }

            if (! Schema::hasTable($cacheTable . '_locks')) {
                Schema::create($cacheTable . '_locks', function (Blueprint $table): void {
                    $table->string('key')->primary();
                    $table->string('owner');
                    $table->integer('expiration');
                });
            }
        }

        parent::beginDatabaseTransaction();
    }
}
