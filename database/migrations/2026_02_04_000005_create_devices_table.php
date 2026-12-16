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
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->string('inv', 20);
            $table->string('ip', 15)->nullable();
            $table->string('serial_number', 20);
            $table->string('login', 20)->nullable();
            $table->string('password', 50)->nullable();
            $table->string('mac_address', 48)->nullable();
            $table->enum('status_transfer', ['keeping', 'at_work', 'written_off', 'disposed_of']);
            $table->enum('status_work', ['in_repair', 'on_work']);
            $table->foreignId('id_cabinet')->nullable()->constrained('cabinets')->cascadeOnDelete();
            $table->foreignId('id_model')->nullable()->constrained('hardware_models')->cascadeOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('devices');
    }
};
