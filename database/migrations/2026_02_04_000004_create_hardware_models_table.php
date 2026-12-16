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
        Schema::create('hardware_models', function (Blueprint $table) {
            $table->id();
            $table->string('name', 25);
            $table->foreignId('id_maker')->constrained('makers')->cascadeOnDelete();
            $table->foreignId('id_type')->constrained('types')->cascadeOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('hardware_models');
    }
};
