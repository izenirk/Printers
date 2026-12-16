<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('transfer_operations', function (Blueprint $table) {
            if (! Schema::hasColumn('transfer_operations', 'source_bucket')) {
                $table->string('source_bucket', 32)->nullable()->after('operation');
            }
        });

        if (Schema::hasTable('supplies')) {
            Schema::table('supplies', function (Blueprint $table) {
                if (Schema::hasColumn('supplies', 'quanity_at_work')) {
                    $table->dropColumn('quanity_at_work');
                }
                if (Schema::hasColumn('supplies', 'quanity_written_off')) {
                    $table->dropColumn('quanity_written_off');
                }
                if (Schema::hasColumn('supplies', 'quanity_disposed_of')) {
                    $table->dropColumn('quanity_disposed_of');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('supplies')) {
            Schema::table('supplies', function (Blueprint $table) {
                if (! Schema::hasColumn('supplies', 'quanity_at_work')) {
                    $table->integer('quanity_at_work')->default(0)->after('quanity');
                }
                if (! Schema::hasColumn('supplies', 'quanity_written_off')) {
                    $table->integer('quanity_written_off')->default(0)->after('quanity_at_work');
                }
                if (! Schema::hasColumn('supplies', 'quanity_disposed_of')) {
                    $table->integer('quanity_disposed_of')->default(0)->after('quanity_written_off');
                }
            });
        }

        Schema::table('transfer_operations', function (Blueprint $table) {
            if (Schema::hasColumn('transfer_operations', 'source_bucket')) {
                $table->dropColumn('source_bucket');
            }
        });
    }
};
