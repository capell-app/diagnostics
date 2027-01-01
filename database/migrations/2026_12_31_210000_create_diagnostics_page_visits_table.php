<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A sample of the visits to public pages: which page, how it ended and how long it took. Nothing about who asked. */
return new class extends Migration
{
    public function up(): void
    {
        $name = TableName::resolve('diagnostics_page_visits');

        if (Schema::hasTable($name)) {
            return;
        }

        // capell-security-scan: dynamic-table the package's own table under the configured prefix
        Schema::create($name, function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('site_id');
            // The day only. A time of day beside an address says more about a visitor than speed needs.
            $table->date('day');
            $table->string('address', 600);
            $table->unsignedSmallInteger('status');
            $table->unsignedInteger('milliseconds');
            $table->boolean('is_stored');
            // How many visits this row stands for.
            $table->unsignedInteger('weight');

            $table->index(['site_id', 'day']);
            $table->index('day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(TableName::resolve('diagnostics_page_visits'));
    }
};
