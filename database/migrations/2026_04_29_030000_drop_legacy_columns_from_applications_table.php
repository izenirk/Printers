<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            if (Schema::hasColumn('applications', 'initiator_id')) {
                $table->dropForeign(['initiator_id']);
            }
        });

        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn([
                'name',
                'description',
                'work_type',
                'request_kind',
                'date',
                'emp_description',
                'date_report',
                'initiator_id',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->string('name', 50)->after('id');
            $table->string('description', 255)->after('name');
            $table->string('work_type', 100)->nullable()->after('description');
            $table->string('request_kind', 20)->default('printer')->after('work_type');
            $table->date('date')->after('status');
            $table->string('emp_description', 255)->after('status');
            $table->date('date_report')->after('emp_description');
            $table->foreignId('initiator_id')->nullable()->after('id_users')->constrained('users')->nullOnDelete();
        });
    }
};
