<?php

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\Application;
use Illuminate\Support\Facades\DB;

$rows = Application::query()
    ->select('users.first_name', 'users.last_name', DB::raw('COUNT(applications.id) as completed_count'))
    ->join('users', 'users.id', '=', 'applications.id_users')
    ->where('applications.status', 'completed')
    ->groupBy('users.id', 'users.first_name', 'users.last_name')
    ->orderByDesc('completed_count')
    ->get();

$mapped = $rows->map(fn ($row) => [
    'user' => trim($row->last_name.' '.$row->first_name),
    'count' => (int) $row->completed_count,
])->values()->all();

echo json_encode($mapped, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), PHP_EOL;
