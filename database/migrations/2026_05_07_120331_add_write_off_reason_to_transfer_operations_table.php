<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transfer_operations', function (Blueprint $table) {
            if (! Schema::hasColumn('transfer_operations', 'write_off_reason')) {
                $table->text('write_off_reason')
                    ->nullable()
                    ->after('operation');
            }
        });
    }

    public function down(): void
    {
        Schema::table('transfer_operations', function (Blueprint $table) {
            if (Schema::hasColumn('transfer_operations', 'write_off_reason')) {
                $table->dropColumn('write_off_reason');
            }
        });
    }
};
