<?php

declare(strict_types=1);

use Capell\Core\Support\TableName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(TableName::resolve('command_palette_runs'), function (Blueprint $table): void {
            $table->mediumText('parameters')->nullable()->change();
        });

        $this->transform(encrypt: true);
    }

    public function down(): void
    {
        $this->transform(encrypt: false);

        Schema::table(TableName::resolve('command_palette_runs'), function (Blueprint $table): void {
            $table->json('parameters')->nullable()->change();
        });
    }

    private function transform(bool $encrypt): void
    {
        DB::table(TableName::resolve('command_palette_runs'))->orderBy('id')->each(function (object $run) use ($encrypt): void {
            $parameters = $run->parameters;

            DB::table(TableName::resolve('command_palette_runs'))->where('id', $run->id)->update([
                'parameters' => is_string($parameters)
                    ? ($encrypt ? Crypt::encryptString($parameters) : Crypt::decryptString($parameters))
                    : null,
            ]);
        });
    }
};
