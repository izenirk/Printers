<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * inv: BIGINT → VARCHAR(20); login/password — расширение длины под веб-доступ к устройствам.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('devices')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE devices MODIFY inv VARCHAR(20) NOT NULL');
            DB::statement('ALTER TABLE devices MODIFY login VARCHAR(20) NULL');
            DB::statement('ALTER TABLE devices MODIFY password VARCHAR(50) NULL');

            return;
        }

        if ($driver === 'sqlite') {
            Schema::table('devices', function (Blueprint $table) {
                $table->string('inv_new', 20)->nullable();
            });
            foreach (DB::table('devices')->orderBy('id')->cursor() as $row) {
                DB::table('devices')->where('id', $row->id)->update([
                    'inv_new' => (string) $row->inv,
                ]);
            }
            Schema::table('devices', function (Blueprint $table) {
                $table->dropColumn('inv');
            });
            Schema::table('devices', function (Blueprint $table) {
                $table->renameColumn('inv_new', 'inv');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('devices')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE devices MODIFY login VARCHAR(5) NULL');
            DB::statement('ALTER TABLE devices MODIFY password VARCHAR(10) NULL');
            DB::statement('ALTER TABLE devices MODIFY inv BIGINT UNSIGNED NOT NULL');

            return;
        }

        if ($driver === 'sqlite') {
            Schema::table('devices', function (Blueprint $table) {
                $table->unsignedBigInteger('inv_old')->nullable();
            });
            foreach (DB::table('devices')->orderBy('id')->cursor() as $row) {
                $inv = (string) $row->inv;
                $asInt = ctype_digit($inv) && $inv !== '' ? (int) $inv : 0;
                DB::table('devices')->where('id', $row->id)->update(['inv_old' => $asInt]);
            }
            Schema::table('devices', function (Blueprint $table) {
                $table->dropColumn('inv');
            });
            Schema::table('devices', function (Blueprint $table) {
                $table->renameColumn('inv_old', 'inv');
            });
        }
    }
};
