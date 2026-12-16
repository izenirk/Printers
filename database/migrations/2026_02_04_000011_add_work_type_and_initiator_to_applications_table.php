<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->string('work_type', 100)->nullable()->after('description');
            $table->foreignId('initiator_id')->nullable()->after('id_users')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropForeign(['initiator_id']);
            $table->dropColumn(['work_type', 'initiator_id']);
        });
    }
};
