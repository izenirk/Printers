<?php

namespace App\Services;

use App\Models\Application;
use App\Models\ExternalRequestStatusEvent;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class AnalyticsEmployeeStatsService
{
    private const ALLOWED_SORT = [
        'name',
        'completed_count',
        'total_seconds',
        'avg_seconds',
        'returned_count',
    ];

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     summary: array<string, mixed>,
     *     users: array<int, array<string, mixed>>,
     *     dateFrom: string,
     *     dateTo: string
     * }
     */
    public function build(array $filters): array
    {
        $tz = config('app.timezone');
        $dateTo = ! empty($filters['date_to'])
            ? Carbon::parse((string) $filters['date_to'], $tz)->endOfDay()
            : now($tz)->endOfDay();
        $dateFrom = ! empty($filters['date_from'])
            ? Carbon::parse((string) $filters['date_from'], $tz)->startOfDay()
            : $dateTo->copy()->subDays(30)->startOfDay();

        $userId = ! empty($filters['user_id']) ? (int) $filters['user_id'] : null;
        $q = mb_strtolower(trim((string) ($filters['q'] ?? '')));
        $sort = (string) ($filters['sort'] ?? 'completed_count');
        if (! in_array($sort, self::ALLOWED_SORT, true)) {
            $sort = 'completed_count';
        }
        $dir = strtolower((string) ($filters['dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        $executorIds = Application::query()
            ->whereNotNull('id_users')
            ->distinct()
            ->pluck('id_users')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($executorIds === []) {
            return [
                'rows' => [],
                'summary' => $this->emptySummary(),
                'users' => [],
                'dateFrom' => $dateFrom->format('Y-m-d'),
                'dateTo' => $dateTo->format('Y-m-d'),
            ];
        }

        $usersQuery = User::query()
            ->whereIn('id', $executorIds)
            ->orderBy('last_name')
            ->orderBy('first_name');

        if ($userId !== null) {
            $usersQuery->where('id', $userId);
        }

        $users = $usersQuery->get(['id', 'first_name', 'last_name', 'login']);

        if ($q !== '') {
            $users = $users->filter(function (User $user) use ($q) {
                $blob = mb_strtolower(trim($user->first_name.' '.$user->last_name.' '.$user->login));

                return str_contains($blob, $q);
            })->values();
        }
        $userIds = $users->pluck('id')->map(fn ($id) => (int) $id)->all();

        if ($userIds === []) {
            return [
                'rows' => [],
                'summary' => $this->emptySummary(),
                'users' => $this->usersForSelect($executorIds),
                'dateFrom' => $dateFrom->format('Y-m-d'),
                'dateTo' => $dateTo->format('Y-m-d'),
            ];
        }

        $completedCounts = Application::query()
            ->select('id_users', DB::raw('COUNT(*) as completed_count'))
            ->where('status', 'completed')
            ->whereIn('id_users', $userIds)
            ->whereBetween('updated_at', [$dateFrom, $dateTo])
            ->groupBy('id_users')
            ->pluck('completed_count', 'id_users');

        $durationByUser = $this->durationSecondsByUser($userIds, $dateFrom, $dateTo);

        $returnedCounts = ExternalRequestStatusEvent::query()
            ->join('applications', 'applications.id', '=', 'external_request_status_events.request_id')
            ->where('external_request_status_events.normalized_status', 'returned_to_work')
            ->whereIn('applications.id_users', $userIds)
            ->whereRaw(
                'COALESCE(external_request_status_events.event_time, external_request_status_events.created_at) BETWEEN ? AND ?',
                [$dateFrom, $dateTo]
            )
            ->groupBy('applications.id_users')
            ->selectRaw('applications.id_users as id_users, COUNT(*) as returned_count')
            ->pluck('returned_count', 'id_users');

        $rows = [];
        foreach ($users as $user) {
            $uid = (int) $user->id;
            $completedCount = (int) ($completedCounts[$uid] ?? 0);
            $duration = $durationByUser[$uid] ?? ['total_seconds' => 0, 'avg_seconds' => null, 'duration_samples' => 0];
            $returnedCount = (int) ($returnedCounts[$uid] ?? 0);

            if ($completedCount === 0 && $returnedCount === 0) {
                continue;
            }

            $totalSeconds = (int) ($duration['total_seconds'] ?? 0);
            $avgSeconds = $duration['avg_seconds'];

            $rows[] = [
                'user_id' => $uid,
                'name' => trim($user->last_name.' '.$user->first_name),
                'login' => (string) $user->login,
                'completed_count' => $completedCount,
                'total_seconds' => $totalSeconds,
                'avg_seconds' => $avgSeconds,
                'total_duration_label' => $this->formatDuration($totalSeconds),
                'avg_duration_label' => $avgSeconds !== null ? $this->formatDuration((int) round($avgSeconds)) : '—',
                'returned_count' => $returnedCount,
            ];
        }

        $rows = $this->sortRows($rows, $sort, $dir);
        $summary = $this->buildSummary($rows);

        return [
            'rows' => $rows,
            'summary' => $summary,
            'users' => $this->usersForSelect($executorIds),
            'dateFrom' => $dateFrom->format('Y-m-d'),
            'dateTo' => $dateTo->format('Y-m-d'),
        ];
    }

    /**
     * @param  array<int>  $userIds
     * @return array<int, array{total_seconds: int, avg_seconds: float|null, duration_samples: int}>
     */
    private function durationSecondsByUser(array $userIds, Carbon $dateFrom, Carbon $dateTo): array
    {
        $applications = Application::query()
            ->where('status', 'completed')
            ->whereIn('id_users', $userIds)
            ->whereBetween('updated_at', [$dateFrom, $dateTo])
            ->get(['id', 'id_users', 'created_at', 'updated_at']);

        if ($applications->isEmpty()) {
            return [];
        }

        $appIds = $applications->pluck('id')->all();

        $startedAtByApp = ExternalRequestStatusEvent::query()
            ->whereIn('request_id', $appIds)
            ->where('normalized_status', 'in_progress')
            ->whereNotNull('event_time')
            ->selectRaw('request_id, MIN(event_time) as started_at')
            ->groupBy('request_id')
            ->pluck('started_at', 'request_id');

        $totals = [];
        foreach ($applications as $application) {
            $uid = (int) $application->id_users;
            $completedAt = $application->updated_at;
            if ($completedAt === null) {
                continue;
            }

            $startedRaw = $startedAtByApp[$application->id] ?? null;
            $startedAt = $startedRaw !== null
                ? Carbon::parse($startedRaw)
                : $application->created_at;

            if ($startedAt === null) {
                continue;
            }

            $seconds = $startedAt->diffInSeconds($completedAt, false);
            if ($seconds <= 0) {
                continue;
            }

            if (! isset($totals[$uid])) {
                $totals[$uid] = ['total_seconds' => 0, 'samples' => []];
            }
            $totals[$uid]['total_seconds'] += $seconds;
            $totals[$uid]['samples'][] = $seconds;
        }

        $result = [];
        foreach ($totals as $uid => $data) {
            $samples = $data['samples'];
            $result[$uid] = [
                'total_seconds' => (int) $data['total_seconds'],
                'avg_seconds' => $samples !== [] ? array_sum($samples) / count($samples) : null,
                'duration_samples' => count($samples),
            ];
        }

        return $result;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function sortRows(array $rows, string $sort, string $dir): array
    {
        usort($rows, function (array $a, array $b) use ($sort, $dir) {
            $cmp = match ($sort) {
                'name' => strcmp((string) $a['name'], (string) $b['name']),
                'total_seconds' => ($a['total_seconds'] ?? 0) <=> ($b['total_seconds'] ?? 0),
                'avg_seconds' => ($a['avg_seconds'] ?? -1) <=> ($b['avg_seconds'] ?? -1),
                'returned_count' => ($a['returned_count'] ?? 0) <=> ($b['returned_count'] ?? 0),
                default => ($a['completed_count'] ?? 0) <=> ($b['completed_count'] ?? 0),
            };

            return $dir === 'asc' ? $cmp : -$cmp;
        });

        return $rows;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function buildSummary(array $rows): array
    {
        $totalCompleted = 0;
        $totalReturned = 0;
        $totalSeconds = 0;
        $avgSamples = [];

        foreach ($rows as $row) {
            $totalCompleted += (int) ($row['completed_count'] ?? 0);
            $totalReturned += (int) ($row['returned_count'] ?? 0);
            $totalSeconds += (int) ($row['total_seconds'] ?? 0);
            if ($row['avg_seconds'] !== null) {
                $avgSamples[] = (float) $row['avg_seconds'];
            }
        }

        $summaryAvg = $avgSamples !== [] ? (int) round(array_sum($avgSamples) / count($avgSamples)) : null;

        return [
            'employees_count' => count($rows),
            'completed_count' => $totalCompleted,
            'returned_count' => $totalReturned,
            'total_seconds' => $totalSeconds,
            'total_duration_label' => $this->formatDuration($totalSeconds),
            'avg_duration_label' => $summaryAvg !== null ? $this->formatDuration($summaryAvg) : '—',
        ];
    }

    /**
     * @param  array<int>  $executorIds
     * @return array<int, array{id: int, label: string}>
     */
    private function usersForSelect(array $executorIds): array
    {
        return User::query()
            ->whereIn('id', $executorIds)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'login'])
            ->map(fn (User $u) => [
                'id' => (int) $u->id,
                'label' => trim($u->last_name.' '.$u->first_name).' ('.$u->login.')',
            ])
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function emptySummary(): array
    {
        return [
            'employees_count' => 0,
            'completed_count' => 0,
            'returned_count' => 0,
            'total_seconds' => 0,
            'total_duration_label' => '—',
            'avg_duration_label' => '—',
        ];
    }

    public function formatDuration(int $seconds): string
    {
        if ($seconds <= 0) {
            return '—';
        }

        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        if ($hours > 0) {
            return $hours.' ч '.($minutes > 0 ? $minutes.' мин' : '');
        }

        if ($minutes > 0) {
            return $minutes.' мин';
        }

        return $seconds.' сек';
    }
}
