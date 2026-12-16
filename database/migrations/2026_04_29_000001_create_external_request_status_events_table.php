<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('external_request_status_events')) {
            return;
        }

        Schema::create('external_request_status_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('request_id');
            $table->string('event_id', 191)->unique();
            $table->string('normalized_status', 32);
            $table->text('comment')->nullable();
            $table->timestamp('event_time')->nullable();
            $table->timestamps();

            $table->index(['request_id', 'normalized_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('external_request_status_events');
    }
};
