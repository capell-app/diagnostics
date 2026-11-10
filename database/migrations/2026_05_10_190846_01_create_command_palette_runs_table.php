<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (TableName::existsAndIsOwned('command_palette_runs', basename(__FILE__, '.php'))) {
            return;
        }

        Schema::create(TableName::resolve('command_palette_runs'), function (Blueprint $table): void {
            $table->id();
            $table->foreignUserId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('command_id')->index();
            $table->string('command_label');
            $table->string('ability')->nullable();
            $table->string('status');
            $table->json('parameters')->nullable();
            $table->text('output')->nullable();
            $table->integer('exit_code')->nullable();
            $table->dateTime('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(TableName::resolve('command_palette_runs'));
    }
};
