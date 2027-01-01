<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string INDEX = 'queue_monitors_created_at_figures_index';

    /**
     * The dashboard counts the jobs of the last days, and old jobs are cleared by age. Without this index both read every
     * job the site ever ran.
     */
    public function up(): void
    {
        if (! Schema::hasTable('queue_monitors') || Schema::hasIndex('queue_monitors', self::INDEX)) {
            return;
        }

        Schema::table('queue_monitors', function (Blueprint $table): void {
            $table->index(['created_at', 'finished_at', 'failed', 'started_at'], self::INDEX);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('queue_monitors') || ! Schema::hasIndex('queue_monitors', self::INDEX)) {
            return;
        }

        Schema::table('queue_monitors', function (Blueprint $table): void {
            $table->dropIndex(self::INDEX);
        });
    }
};
