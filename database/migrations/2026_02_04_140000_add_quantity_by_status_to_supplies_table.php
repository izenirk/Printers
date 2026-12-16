<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplies', function (Blueprint $table) {
            $table->integer('quanity_at_work')->default(0)->after('quanity');
            $table->integer('quanity_written_off')->default(0)->after('quanity_at_work');
            $table->integer('quanity_disposed_of')->default(0)->after('quanity_written_off');
        });
    }

    public function down(): void
    {
        Schema::table('supplies', function (Blueprint $table) {
            $table->dropColumn(['quanity_at_work', 'quanity_written_off', 'quanity_disposed_of']);
        });
    }
};
