<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->string('external_source', 32)->nullable()->after('initiator_id');
            $table->unsignedBigInteger('external_id')->nullable()->after('external_source');
            $table->unique(['external_source', 'external_id'], 'applications_external_unique');
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropUnique('applications_external_unique');
            $table->dropColumn(['external_source', 'external_id']);
        });
    }
};
