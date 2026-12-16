<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('types')) {
            return;
        }

        Schema::table('types', function (Blueprint $table) {
            $table->string('category_new', 16)->nullable()->after('name');
        });

        foreach (DB::table('types')->orderBy('id')->cursor() as $row) {
            $raw = $row->category;
            $isSupply = $raw === true || $raw === 1 || $raw === '1' || (int) $raw === 1;
            $val = $isSupply ? 'supplies' : 'device';
            DB::table('types')->where('id', $row->id)->update(['category_new' => $val]);
        }

        Schema::table('types', function (Blueprint $table) {
            $table->dropColumn('category');
        });

        Schema::table('types', function (Blueprint $table) {
            $table->renameColumn('category_new', 'category');
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE types MODIFY COLUMN category ENUM('device','supplies') NOT NULL");
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('types')) {
            return;
        }

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE types MODIFY COLUMN category VARCHAR(16) NOT NULL');
        }

        Schema::table('types', function (Blueprint $table) {
            $table->boolean('category_old')->default(false)->after('name');
        });

        foreach (DB::table('types')->orderBy('id')->cursor() as $row) {
            $b = $row->category === 'supplies' ? 1 : 0;
            DB::table('types')->where('id', $row->id)->update(['category_old' => $b]);
        }

        Schema::table('types', function (Blueprint $table) {
            $table->dropColumn('category');
        });

        Schema::table('types', function (Blueprint $table) {
            $table->renameColumn('category_old', 'category');
        });
    }
};
