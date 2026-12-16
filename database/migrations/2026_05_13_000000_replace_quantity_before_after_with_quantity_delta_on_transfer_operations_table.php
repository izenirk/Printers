<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('transfer_operations')) {
            return;
        }

        Schema::table('transfer_operations', function (Blueprint $table) {
            if (! Schema::hasColumn('transfer_operations', 'quantity_delta')) {
                $table->integer('quantity_delta')->nullable()->after('quantity');
            }
        });

        if (Schema::hasColumn('transfer_operations', 'quantity_before')
            && Schema::hasColumn('transfer_operations', 'quantity_after')) {
            DB::statement(
                'UPDATE transfer_operations SET quantity_delta = quantity_after - quantity_before WHERE quantity_before IS NOT NULL AND quantity_after IS NOT NULL'
            );
        }

        Schema::table('transfer_operations', function (Blueprint $table) {
            if (Schema::hasColumn('transfer_operations', 'quantity_before')) {
                $table->dropColumn('quantity_before');
            }
            if (Schema::hasColumn('transfer_operations', 'quantity_after')) {
                $table->dropColumn('quantity_after');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('transfer_operations')) {
            return;
        }

        Schema::table('transfer_operations', function (Blueprint $table) {
            if (! Schema::hasColumn('transfer_operations', 'quantity_before')) {
                $table->integer('quantity_before')->nullable()->after('quantity');
            }
            if (! Schema::hasColumn('transfer_operations', 'quantity_after')) {
                $table->integer('quantity_after')->nullable()->after('quantity_before');
            }
        });

        if (Schema::hasColumn('transfer_operations', 'quantity_delta')) {
            Schema::table('transfer_operations', function (Blueprint $table) {
                $table->dropColumn('quantity_delta');
            });
        }
    }
};
