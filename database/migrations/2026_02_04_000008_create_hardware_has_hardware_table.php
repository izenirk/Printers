<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('hardware_has_hardware', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_model_device')->nullable()->constrained('hardware_models')->cascadeOnDelete();
            $table->foreignId('id_model_supplies')->nullable()->constrained('hardware_models')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('hardware_has_hardware');
    }
};
