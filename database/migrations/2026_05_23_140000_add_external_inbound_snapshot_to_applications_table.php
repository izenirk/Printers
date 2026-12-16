<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            if (! Schema::hasColumn('applications', 'external_inbound_snapshot')) {
                $table->json('external_inbound_snapshot')->nullable()->after('external_initiator_name');
            }
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            if (Schema::hasColumn('applications', 'external_inbound_snapshot')) {
                $table->dropColumn('external_inbound_snapshot');
            }
        });
    }
};
