<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('transfer_operations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_supply')->constrained('supplies')->cascadeOnDelete();
            $table->integer('quantity');
            $table->enum('operation', ['keeping', 'at_work', 'written_off', 'disposed_of']);
            $table->string('document_path', 500)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transfer_operations');
    }
};
