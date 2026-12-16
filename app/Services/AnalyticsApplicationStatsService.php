<?php

namespace App\Services;

use App\Models\Application;
use App\Models\User;
use App\Services\ExternalMonitoring\ExternalRequestDetailsFetcher;
use App\Support\ApplicationAnalyticsPresenter;
use App\Support\ExternalRequestWorkType;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AnalyticsApplicationStatsService
{
    private const ALLOWED_SORT = [
        'name',
        'total_count',
        'print_count',
        'service_count',
        'other_count',
        'requests_per_week',
        'last_date',
    ];

    public function __construct(
        private ApplicationAnalyticsPresenter $presenter = new ApplicationAnalyticsPresenter,
        private ?ExternalRequestDetailsFetcher $detailsFetcher = null,
    ) {}

    private function detailsFetcher(): ExternalRequestDetailsFetcher
    {
        return $this->detailsFetcher ?? app(ExternalRequestDetailsFetcher::class);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     summary: array<string, mixed>,
     *     initiatorOptions: array<int, array{value: string, label: string}>,
     *     workTypeOptions: array<int, array{value: string, label: string}>,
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

        $status = trim((string) ($filters['status'] ?? ''));
        $workTypeFilter = trim((string) ($filters['work_type'] ?? ''));
        $initiatorFilter = trim((string) ($filters['initiator'] ?? ''));
        $q = mb_strtolower(trim((string) ($filters['q'] ?? '')));
        $sort = (string) ($filters['sort'] ?? 'total_count');
        if (! in_array($sort, self::ALLOWED_SORT, true)) {
            $sort = 'total_count';
        }
        $dir = strtolower((string) ($filters['dir'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';

        $daysInPeriod = max(1, $dateFrom->copy()->startOfDay()->diffInDays($dateTo->copy()->startOfDay()) + 1);
        $weeksInPeriod = max($daysInPeriod / 7, 1 / 7);

        $query = Application::query()
            ->select([
                'id', 'status', 'external_source', 'external_id',
                'external_initiator_name', 'external_inbound_snapshot', 'display_date', 'created_at',
            ])
            ->whereRaw('DATE(COALESCE(display_date, created_at)) >= ?', [$dateFrom->format('Y-m-d')])
            ->whereRaw('DATE(COALESCE(display_date, created_at)) <= ?', [$dateTo->format('Y-m-d')]);

        if ($status !== '' && in_array($status, Application::STATUSES, true)) {
            $query->where('status', $status);
        }

        /** @var Collection<int, Application> $applications */
        $applications = $query->orderBy('id')->get();

        $userNamesByLogin = $this->userDisplayNamesByLogin();
        $externalDetailsByRequestId = $this->loadExternalDetailsByRequestId($applications);

        $initiatorLabels = [];
        $matchedApps = [];

        foreach ($applications as $application) {
            $externalDetails = $this->externalDetailsForApplication($application, $externalDetailsByRequestId);
            $initiator = $this->presenter->initiatorLabel($application, $userNamesByLogin, $externalDetails);
            if ($initiator !== '—') {
                $initiatorLabels[$initiator] = $initiator;
            }

            $workTypeInfo = $this->presenter->workTypeInfo($application);

            if ($workTypeFilter !== '' && ! $this->matchesWorkTypeFilter($workTypeFilter, $workTypeInfo)) {
                continue;
            }

            if ($initiatorFilter !== '' && $initiator !== $initiatorFilter) {
                continue;
            }

            if ($q !== '' && ! str_contains(mb_strtolower($initiator), $q)) {
                continue;
            }

            $appDate = $this->presenter->applicationDate($application);

            $matchedApps[] = [
                'initiator' => $initiator,
                'category' => $workTypeInfo['category'],
                'date' => $appDate,
            ];
        }

        ksort($initiatorLabels, SORT_FLAG_CASE | SORT_NATURAL);
        $initiatorOptions = array_map(
            fn (string $label) => ['value' => $label, 'label' => $label],
            array_values($initiatorLabels),
        );

        $aggregated = [];
        foreach ($matchedApps as $item) {
            $key = $item['initiator'];
            if (! isset($aggregated[$key])) {
                $aggregated[$key] = [
                    'initiator' => $key,
                    'total_count' => 0,
                    'print_count' => 0,
                    'service_count' => 0,
                    'other_count' => 0,
                    'last_date' => null,
                ];
            }

            $aggregated[$key]['total_count']++;
            match ($item['category']) {
                ApplicationAnalyticsPresenter::CATEGORY_PRINT => $aggregated[$key]['print_count']++,
                ApplicationAnalyticsPresenter::CATEGORY_SERVICE => $aggregated[$key]['service_count']++,
                default => $aggregated[$key]['other_count']++,
            };

            $dateStr = $item['date']->format('Y-m-d');
            if ($aggregated[$key]['last_date'] === null || $dateStr > $aggregated[$key]['last_date']) {
                $aggregated[$key]['last_date'] = $dateStr;
            }
        }

        $rows = [];
        foreach ($aggregated as $row) {
            $total = (int) $row['total_count'];
            $rows[] = [
                'initiator' => (string) $row['initiator'],
                'total_count' => $total,
                'print_count' => (int) $row['print_count'],
                'service_count' => (int) $row['service_count'],
                'other_count' => (int) $row['other_count'],
                'requests_per_week' => round($total / $weeksInPeriod, 1),
                'last_date' => (string) ($row['last_date'] ?? ''),
                'last_date_label' => $row['last_date'] !== null
                    ? Carbon::parse((string) $row['last_date'])->format('d.m.Y')
                    : '—',
            ];
        }

        $rows = $this->sortRows($rows, $sort, $dir);
        $summary = $this->buildSummary($matchedApps, count($aggregated), $daysInPeriod);

        return [
            'rows' => $rows,
            'summary' => $summary,
            'initiatorOptions' => $initiatorOptions,
            'workTypeOptions' => $this->workTypeOptions(),
            'dateFrom' => $dateFrom->format('Y-m-d'),
            'dateTo' => $dateTo->format('Y-m-d'),
        ];
    }

    /**
     * @param  array{category: string, label: string}  $workTypeInfo
     */
    private function matchesWorkTypeFilter(string $filter, array $workTypeInfo): bool
    {
        return match ($filter) {
            ExternalRequestWorkType::LABEL_PRINT => $workTypeInfo['category'] === ApplicationAnalyticsPresenter::CATEGORY_PRINT,
            ExternalRequestWorkType::LABEL_PRINTER_SERVICE => $workTypeInfo['category'] === ApplicationAnalyticsPresenter::CATEGORY_SERVICE,
            ApplicationAnalyticsPresenter::CATEGORY_OTHER => $workTypeInfo['category'] === ApplicationAnalyticsPresenter::CATEGORY_OTHER,
            default => true,
        };
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function sortRows(array $rows, string $sort, string $dir): array
    {
        usort($rows, function (array $a, array $b) use ($sort, $dir) {
            $cmp = match ($sort) {
                'name' => strcmp((string) $a['initiator'], (string) $b['initiator']),
                'print_count' => ($a['print_count'] ?? 0) <=> ($b['print_count'] ?? 0),
                'service_count' => ($a['service_count'] ?? 0) <=> ($b['service_count'] ?? 0),
                'other_count' => ($a['other_count'] ?? 0) <=> ($b['other_count'] ?? 0),
                'requests_per_week' => ($a['requests_per_week'] ?? 0) <=> ($b['requests_per_week'] ?? 0),
                'last_date' => strcmp((string) ($a['last_date'] ?? ''), (string) ($b['last_date'] ?? '')),
                default => ($a['total_count'] ?? 0) <=> ($b['total_count'] ?? 0),
            };

            return $dir === 'asc' ? $cmp : -$cmp;
        });

        return $rows;
    }

    /**
     * @param  array<int, array{initiator: string, category: string, date: Carbon}>  $matchedApps
     * @return array<string, mixed>
     */
    private function buildSummary(array $matchedApps, int $uniqueInitiators, int $daysInPeriod): array
    {
        $total = count($matchedApps);
        $printCount = 0;
        $serviceCount = 0;
        $otherCount = 0;

        foreach ($matchedApps as $item) {
            match ($item['category']) {
                ApplicationAnalyticsPresenter::CATEGORY_PRINT => $printCount++,
                ApplicationAnalyticsPresenter::CATEGORY_SERVICE => $serviceCount++,
                default => $otherCount++,
            };
        }

        $avgPerDay = $daysInPeriod > 0 ? round($total / $daysInPeriod, 1) : 0.0;

        return [
            'total_applications' => $total,
            'unique_initiators' => $uniqueInitiators,
            'avg_per_day' => $avgPerDay,
            'print_count' => $printCount,
            'service_count' => $serviceCount,
            'other_count' => $otherCount,
        ];
    }

    /**
     * @param  Collection<int, Application>  $applications
     * @return array<int, array<string, mixed>|null>
     */
    private function loadExternalDetailsByRequestId(Collection $applications): array
    {
        $externalIds = $applications
            ->filter(fn (Application $application) => $application->external_source === 'external_requests'
                && is_numeric($application->external_id))
            ->pluck('external_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($externalIds === []) {
            return [];
        }

        return $this->detailsFetcher()->fetchManyByIds($externalIds);
    }

    /**
     * @param  array<int, array<string, mixed>|null>  $externalDetailsByRequestId
     */
    private function externalDetailsForApplication(Application $application, array $externalDetailsByRequestId): ?array
    {
        if ($application->external_source !== 'external_requests' || ! is_numeric($application->external_id)) {
            return null;
        }

        $details = $externalDetailsByRequestId[(int) $application->external_id] ?? null;

        return is_array($details) ? $details : null;
    }

    /**
     * @return array<string, string> login (lower case) => ФИО
     */
    private function userDisplayNamesByLogin(): array
    {
        $map = [];
        foreach (User::query()->get(['login', 'first_name', 'last_name']) as $user) {
            $name = trim($user->last_name.' '.$user->first_name);
            $login = trim((string) $user->login);
            if ($name === '' || $login === '') {
                continue;
            }
            $map[mb_strtolower($login)] = $name;
        }

        return $map;
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function workTypeOptions(): array
    {
        return [
            ['value' => ExternalRequestWorkType::LABEL_PRINT, 'label' => ExternalRequestWorkType::LABEL_PRINT],
            ['value' => ExternalRequestWorkType::LABEL_PRINTER_SERVICE, 'label' => ExternalRequestWorkType::LABEL_PRINTER_SERVICE],
            ['value' => ApplicationAnalyticsPresenter::CATEGORY_OTHER, 'label' => 'Прочее'],
        ];
    }
}
