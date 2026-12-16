<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Пароль веб-интерфейса устройства: reversible encryption (APP_KEY), колонка TEXT под ciphertext.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('devices')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE devices MODIFY password TEXT NULL');
        } elseif ($driver === 'sqlite') {
            Schema::table('devices', function (Blueprint $table) {
                $table->text('password')->nullable()->change();
            });
        }

        foreach (DB::table('devices')->orderBy('id')->cursor() as $row) {
            $plain = $row->password;
            if ($plain === null || $plain === '') {
                continue;
            }

            try {
                Crypt::decryptString($plain);
            } catch (DecryptException) {
                DB::table('devices')->where('id', $row->id)->update([
                    'password' => Crypt::encryptString($plain),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('devices')) {
            return;
        }

        foreach (DB::table('devices')->orderBy('id')->cursor() as $row) {
            $stored = $row->password;
            if ($stored === null || $stored === '') {
                continue;
            }

            try {
                $plain = Crypt::decryptString($stored);
            } catch (DecryptException) {
                continue;
            }

            DB::table('devices')->where('id', $row->id)->update([
                'password' => $plain,
            ]);
        }

        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE devices MODIFY password VARCHAR(50) NULL');
        } elseif ($driver === 'sqlite') {
            Schema::table('devices', function (Blueprint $table) {
                $table->string('password', 50)->nullable()->change();
            });
        }
    }
};
