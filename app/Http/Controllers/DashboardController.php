<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Device;
use App\Models\Supply;
use App\Models\TonerReading;
use App\Models\TransferOperation;
use App\Support\SpaPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

/** Дашборд: сводки по заявкам/устройствам/тонеру; для senior — запуск фоновых artisan-команд. */
class DashboardController extends Controller
{
    /** @var array<string, string> */
    private const DASHBOARD_COMMANDS = [
        'monitoring-toner' => 'monitoring:toner',
        'monitoring-poll' => 'monitoring:poll',
        'analytics-collect-toner' => 'analytics:collect-toner',
    ];

    public function __invoke(Request $request)
    {
        $days = 30;
        $from = now()->subDays($days)->startOfDay();

        $completedByUser = Application::query()
            ->select('users.id', 'users.first_name', 'users.last_name', DB::raw('COUNT(applications.id) as completed_count'))
            ->join('users', 'users.id', '=', 'applications.id_users')
            ->where('applications.status', 'completed')
            ->where('applications.updated_at', '>=', $from)
            ->groupBy('users.id', 'users.first_name', 'users.last_name')
            ->orderByDesc('completed_count')
            ->get()
            ->map(fn ($row) => [
                'user' => trim($row->last_name.' '.$row->first_name),
                'count' => (int) $row->completed_count,
            ])
            ->values()
            ->all();

        $devicesByWorkStatus = [
            'on_work' => (int) Device::query()->notArchived()->where('status_work', 'on_work')->count(),
            'in_repair' => (int) Device::query()->notArchived()->where('status_work', 'in_repair')->count(),
        ];

        $devicesArchiveStatus = [
            'active' => (int) Device::query()->notArchived()->count(),
            'archived' => (int) Device::query()->whereNotNull('archived_at')->count(),
        ];

        $suppliesArchiveStatus = [
            'active' => (int) Supply::query()->notArchived()->count(),
            'archived' => (int) Supply::query()->archived()->count(),
        ];

        $analyticsSummary = [
            'days' => $days,
            'opsCount' => (int) TransferOperation::query()->where('created_at', '>=', $from)->count(),
            'writtenOff' => (int) TransferOperation::query()
                ->where('created_at', '>=', $from)
                ->where('operation', 'written_off')
                ->sum('quantity'),
            'tonerCount' => (int) TonerReading::query()->where('created_at', '>=', $from)->count(),
            'completedCount' => (int) Application::query()
                ->where('status', 'completed')
                ->where('updated_at', '>=', $from)
                ->count(),
        ];

        return SpaPage::render('Dashboard', [
            'completedByUser' => $completedByUser,
            'devicesByWorkStatus' => $devicesByWorkStatus,
            'devicesArchiveStatus' => $devicesArchiveStatus,
            'suppliesArchiveStatus' => $suppliesArchiveStatus,
            'analyticsSummary' => $analyticsSummary,
        ]);
    }

    public function runScript(Request $request, string $script)
    {
        $command = self::DASHBOARD_COMMANDS[$script] ?? null;
        if ($command === null) {
            return redirect()->route('dashboard')->with('dashboard_script_error', 'Неизвестный скрипт.');
        }

        try {
            Process::path(base_path())->start([PHP_BINARY, 'artisan', $command]);

            return redirect()
                ->route('dashboard')
                ->with('dashboard_script_status', "Скрипт {$command} запущен в фоне.");
        } catch (\Throwable $e) {
            return redirect()->route('dashboard')->with('dashboard_script_error', "Ошибка запуска {$command}: ".$e->getMessage());
        }
    }
}
