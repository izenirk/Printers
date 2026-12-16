<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->json('monitoring_toner_last_ok')->nullable()->after('archived_at');
            $table->timestamp('monitoring_toner_last_ok_at')->nullable()->after('monitoring_toner_last_ok');
        });
    }

    public function down(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn(['monitoring_toner_last_ok', 'monitoring_toner_last_ok_at']);
        });
    }
};
