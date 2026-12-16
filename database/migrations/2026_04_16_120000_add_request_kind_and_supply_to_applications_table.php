<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->string('request_kind', 20)->default('printer')->after('work_type');
            $table->foreignId('id_supply')->nullable()->after('id_users')->constrained('supplies')->nullOnDelete();
            $table->unsignedInteger('supply_quantity')->nullable()->after('id_supply');
        });

        DB::table('applications')->whereNull('request_kind')->update(['request_kind' => 'printer']);
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropForeign(['id_supply']);
            $table->dropColumn(['request_kind', 'id_supply', 'supply_quantity']);
        });
    }
};
