<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * id_model → id_model_device, id_model1 → id_model_supplies (совместимость устройство ↔ расходник).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('hardware_has_hardware')) {
            return;
        }
        if (! Schema::hasColumn('hardware_has_hardware', 'id_model')) {
            return;
        }

        Schema::table('hardware_has_hardware', function (Blueprint $table) {
            $table->dropForeign(['id_model']);
            $table->dropForeign(['id_model1']);
        });

        Schema::table('hardware_has_hardware', function (Blueprint $table) {
            $table->renameColumn('id_model', 'id_model_device');
            $table->renameColumn('id_model1', 'id_model_supplies');
        });

        Schema::table('hardware_has_hardware', function (Blueprint $table) {
            $table->foreign('id_model_device')
                ->references('id')
                ->on('hardware_models')
                ->cascadeOnDelete();
            $table->foreign('id_model_supplies')
                ->references('id')
                ->on('hardware_models')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('hardware_has_hardware')) {
            return;
        }
        if (! Schema::hasColumn('hardware_has_hardware', 'id_model_device')) {
            return;
        }

        Schema::table('hardware_has_hardware', function (Blueprint $table) {
            $table->dropForeign(['id_model_device']);
            $table->dropForeign(['id_model_supplies']);
        });

        Schema::table('hardware_has_hardware', function (Blueprint $table) {
            $table->renameColumn('id_model_device', 'id_model');
            $table->renameColumn('id_model_supplies', 'id_model1');
        });

        Schema::table('hardware_has_hardware', function (Blueprint $table) {
            $table->foreign('id_model')
                ->references('id')
                ->on('hardware_models')
                ->cascadeOnDelete();
            $table->foreign('id_model1')
                ->references('id')
                ->on('hardware_models')
                ->cascadeOnDelete();
        });
    }
};
