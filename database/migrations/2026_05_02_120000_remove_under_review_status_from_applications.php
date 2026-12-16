<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('applications')) {
            return;
        }

        DB::table('applications')->where('status', 'under_review')->update(['status' => 'completed']);

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE applications MODIFY status ENUM('new','at_work','completed') NOT NULL");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            return;
        }

        if (! Schema::hasTable('applications')) {
            return;
        }

        DB::statement("ALTER TABLE applications MODIFY status ENUM('new','at_work','under_review','completed') NOT NULL");
    }
};
