<?php

require __DIR__.'/vendor/autoload.php';
$app = require_once __DIR__.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use Illuminate\Support\Facades\DB;

$sql = file_get_contents(__DIR__.'/dump.sql');
$statements = preg_split('/;\s*(\r\n|\r|\n)/', $sql);

DB::statement('PRAGMA foreign_keys = OFF;');
DB::statement('PRAGMA ignore_check_constraints = ON;');

$problemTables = ['devices', 'supplies', 'transfer_operations'];

foreach ($statements as $stmt) {
    $stmt = trim($stmt);
    if (preg_match('/^CREATE TABLE\s+`?(\w+)`?\s*\((.*)\)/is', $stmt, $m)) {
        $table = $m[1];
        if (!in_array($table, $problemTables)) continue;

        $body = $m[2];
        $lines = explode("\n", $body);
        $cleanLines = [];
        foreach ($lines as $line) {
            $line = trim($line, " \t\n\r\0\x0B,");
            if ($line === '') continue;
            if (preg_match('/^(PRIMARY KEY|KEY|UNIQUE KEY|CONSTRAINT|FULLTEXT|INDEX)\b/i', $line)) continue;

            $line = preg_replace('/`(\w+)`\s+(?:big)?int(?:\(\d+\))?\s+(?:unsigned\s+)?NOT NULL\s+AUTO_INCREMENT/i', '`$1` INTEGER PRIMARY KEY AUTOINCREMENT', $line);
            $line = preg_replace('/\bunsigned\b/i', '', $line);
            $line = preg_replace('/\bCHARACTER SET\s+\w+/i', '', $line);
            $line = preg_replace('/\bCOLLATE\s+\w+/i', '', $line);
            $line = preg_replace('/\bON UPDATE CURRENT_TIMESTAMP\b/i', '', $line);
            $line = preg_replace('/\bCOMMENT\s+\'[^\']*\'/i', '', $line);
            $line = preg_replace('/\benum\([^)]+\)/i', 'TEXT', $line);
            $cleanLines[] = $line;
        }

        DB::statement("DROP TABLE IF EXISTS `{$table}`;");
        $createSqlite = "CREATE TABLE `{$table}` (\n" . implode(",\n", $cleanLines) . "\n);";
        DB::unprepared($createSqlite);
        echo "RECREATED: {$table}\n";
    }
}

$cleared = [];

foreach ($statements as $stmt) {
    $stmt = trim($stmt);
    if (!preg_match('/^INSERT\s+(IGNORE\s+)?INTO\s+`?(\w+)`?/i', $stmt, $m)) {
        continue;
    }

    $table = $m[2];
    if ($table === 'migrations') continue;

    try {
        if (!isset($cleared[$table])) {
            DB::table($table)->delete();
            $cleared[$table] = true;
        }

        $clean = str_replace(["\\'", '\\"', '\\r', '\\n'], ["''", '"', "\r", "\n"], $stmt);
        $clean = preg_replace('/^INSERT\s+IGNORE\s+INTO/i', 'INSERT INTO', $clean);

        DB::unprepared($clean . ';');
        echo "OK: {$table}\n";
    } catch (\Throwable $e) {
        echo "ERROR [{$table}]: " . mb_substr($e->getMessage(), 0, 220) . "\n";
    }
}

DB::statement('PRAGMA ignore_check_constraints = OFF;');
DB::statement('PRAGMA foreign_keys = ON;');
echo "DONE\n";
