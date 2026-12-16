<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        if (! Schema::hasColumn('applications', 'status')) {
            return;
        }

        $row = DB::selectOne(
            "SELECT COLUMN_TYPE
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'applications'
               AND COLUMN_NAME = 'status'"
        );
        $columnType = $row->COLUMN_TYPE ?? '';
        if (is_string($columnType) && str_contains(strtolower($columnType), "'new'")) {
            return;
        }

        DB::statement("ALTER TABLE applications MODIFY status ENUM('new','at_work','under_review','completed') NOT NULL");
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        if (! Schema::hasColumn('applications', 'status')) {
            return;
        }

        $row = DB::selectOne(
            "SELECT COLUMN_TYPE
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE()
               AND TABLE_NAME = 'applications'
               AND COLUMN_NAME = 'status'"
        );
        $columnType = $row->COLUMN_TYPE ?? '';
        if (! (is_string($columnType) && str_contains(strtolower($columnType), "'new'"))) {
            return;
        }

        DB::statement("ALTER TABLE applications MODIFY status ENUM('at_work','under_review','completed') NOT NULL");
    }
};

