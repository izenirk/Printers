<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('monitoring_devices');
    }

    public function down(): void
    {
        if (Schema::hasTable('monitoring_devices')) {
            return;
        }

        Schema::create('monitoring_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('ip', 255);
            $table->string('model', 500)->nullable();
            $table->text('sys_descr')->nullable();
            $table->string('sys_name', 255)->nullable();
            $table->string('username', 255)->nullable();
            $table->string('password', 255)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'ip']);
        });
    }
};
