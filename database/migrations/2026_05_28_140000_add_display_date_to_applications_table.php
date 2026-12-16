<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('applications', 'display_date')) {
            Schema::table('applications', function (Blueprint $table) {
                $table->date('display_date')->nullable()->after('external_inbound_snapshot');
            });
        }

        DB::table('applications')
            ->whereNotNull('external_inbound_snapshot')
            ->orderBy('id')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $snapshot = json_decode((string) $row->external_inbound_snapshot, true);
                    if (! is_array($snapshot)) {
                        continue;
                    }
                    $raw = $snapshot['display_date'] ?? null;
                    if (! is_string($raw) && ! is_numeric($raw)) {
                        continue;
                    }
                    $raw = trim((string) $raw);
                    if ($raw === '') {
                        continue;
                    }
                    try {
                        DB::table('applications')
                            ->where('id', $row->id)
                            ->update(['display_date' => Carbon::parse($raw)->toDateString()]);
                    } catch (\Throwable) {
                        // пропускаем некорректные значения в snapshot
                    }
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('applications', 'display_date')) {
            Schema::table('applications', function (Blueprint $table) {
                $table->dropColumn('display_date');
            });
        }
    }
};
