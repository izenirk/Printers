<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications_has_supplies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_application')->constrained('applications')->cascadeOnDelete();
            $table->foreignId('id_supply')->constrained('supplies')->cascadeOnDelete();
            $table->unsignedInteger('supplies_quanity');
            $table->unique(['id_application', 'id_supply'], 'ahs_app_supply_unique');
        });

        if (Schema::hasColumn('applications', 'id_supply')) {
            $rows = DB::table('applications')
                ->whereNotNull('id_supply')
                ->select(['id', 'id_supply', 'supply_quantity'])
                ->get();

            foreach ($rows as $row) {
                $qty = (int) ($row->supply_quantity ?? 0);
                if ($qty < 1) {
                    $qty = 1;
                }
                DB::table('applications_has_supplies')->insert([
                    'id_application' => (int) $row->id,
                    'id_supply' => (int) $row->id_supply,
                    'supplies_quanity' => $qty,
                ]);
            }
        }

        Schema::table('applications', function (Blueprint $table) {
            if (Schema::hasColumn('applications', 'id_supply')) {
                $table->dropForeign(['id_supply']);
            }
        });

        Schema::table('applications', function (Blueprint $table) {
            if (Schema::hasColumn('applications', 'supply_quantity')) {
                $table->dropColumn('supply_quantity');
            }
            if (Schema::hasColumn('applications', 'id_supply')) {
                $table->dropColumn('id_supply');
            }
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            if (! Schema::hasColumn('applications', 'id_supply')) {
                $table->foreignId('id_supply')->nullable()->after('id_users')->constrained('supplies')->nullOnDelete();
            }
            if (! Schema::hasColumn('applications', 'supply_quantity')) {
                $table->unsignedInteger('supply_quantity')->nullable()->after('id_supply');
            }
        });

        if (Schema::hasTable('applications_has_supplies')) {
            $pivot = DB::table('applications_has_supplies')
                ->selectRaw('id_application, MIN(id_supply) as id_supply, SUM(supplies_quanity) as supply_quantity')
                ->groupBy('id_application')
                ->get();

            foreach ($pivot as $row) {
                DB::table('applications')
                    ->where('id', $row->id_application)
                    ->update([
                        'id_supply' => (int) $row->id_supply,
                        'supply_quantity' => (int) $row->supply_quantity,
                    ]);
            }

            Schema::dropIfExists('applications_has_supplies');
        }
    }
};
