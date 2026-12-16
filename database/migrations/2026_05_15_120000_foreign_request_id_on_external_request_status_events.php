<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * request_id — локальный id заявки (applications.id); см. ExternalRequestStatusController.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('external_request_status_events') || ! Schema::hasTable('applications')) {
            return;
        }

        $appIds = DB::table('applications')->pluck('id');
        if ($appIds->isEmpty()) {
            DB::table('external_request_status_events')->delete();
        } else {
            DB::table('external_request_status_events')
                ->whereNotIn('request_id', $appIds->all())
                ->delete();
        }

        Schema::table('external_request_status_events', function (Blueprint $table) {
            $table->foreign('request_id')
                ->references('id')
                ->on('applications')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('external_request_status_events')) {
            return;
        }

        Schema::table('external_request_status_events', function (Blueprint $table) {
            $table->dropForeign(['request_id']);
        });
    }
};
