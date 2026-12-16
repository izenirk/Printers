<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Наименование модели устройства/расходника: VARCHAR(25) → VARCHAR(255). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hardware_models')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE hardware_models MODIFY name VARCHAR(255) NOT NULL');

            return;
        }

        if ($driver === 'sqlite') {
            Schema::table('hardware_models', function (Blueprint $table) {
                $table->string('name_new', 255)->nullable();
            });
            foreach (DB::table('hardware_models')->orderBy('id')->cursor() as $row) {
                DB::table('hardware_models')->where('id', $row->id)->update([
                    'name_new' => $row->name,
                ]);
            }
            Schema::table('hardware_models', function (Blueprint $table) {
                $table->dropColumn('name');
            });
            Schema::table('hardware_models', function (Blueprint $table) {
                $table->renameColumn('name_new', 'name');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('hardware_models')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE hardware_models MODIFY name VARCHAR(25) NOT NULL');

            return;
        }

        if ($driver === 'sqlite') {
            Schema::table('hardware_models', function (Blueprint $table) {
                $table->string('name_old', 25)->nullable();
            });
            foreach (DB::table('hardware_models')->orderBy('id')->cursor() as $row) {
                $name = (string) $row->name;
                DB::table('hardware_models')->where('id', $row->id)->update([
                    'name_old' => mb_substr($name, 0, 25),
                ]);
            }
            Schema::table('hardware_models', function (Blueprint $table) {
                $table->dropColumn('name');
            });
            Schema::table('hardware_models', function (Blueprint $table) {
                $table->renameColumn('name_old', 'name');
            });
        }
    }
};
