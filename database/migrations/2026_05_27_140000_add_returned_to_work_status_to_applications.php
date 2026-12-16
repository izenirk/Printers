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

        if (Schema::hasColumn('applications', 'return_to_work_reason')) {
            DB::table('applications')
                ->where('status', 'at_work')
                ->whereNotNull('return_to_work_reason')
                ->whereRaw("TRIM(return_to_work_reason) <> ''")
                ->update(['status' => 'returned_to_work']);
        }

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE applications MODIFY status ENUM('new','at_work','returned_to_work','completed') NOT NULL");
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('applications')) {
            return;
        }

        DB::table('applications')
            ->where('status', 'returned_to_work')
            ->update(['status' => 'at_work']);

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE applications MODIFY status ENUM('new','at_work','completed') NOT NULL");
        }
    }
};
