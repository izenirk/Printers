<?php

namespace App\Http\Controllers;

use App\Models\Cabinet;
use App\Models\Device;
use App\Models\Supply;
use App\Models\TonerReading;
use App\Models\TransferOperation;
use App\Models\Application;
use App\Services\AnalyticsApplicationStatsService;
use App\Services\AnalyticsAvailabilityService;
use App\Services\AnalyticsChartData;
use App\Services\AnalyticsEmployeeStatsService;
use App\Services\AnalyticsPeriodMetrics;
use App\Support\ApplicationAnalyticsPresenter;
use App\Support\CsvExcelExport;
use App\Support\ExternalRequestWorkType;
use App\Support\FilterProps;
use App\Support\PaginationPerPage;
use App\Support\SpaPage;
use App\Support\TransferOperationAnalytics;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Аналитика и выгрузки: тонер, расходники, графики; часть действий только для senior. */
class AnalyticsController extends Controller
{
    /** Макс. строк в PDF по тонеру (dompdf исчерпывает память на больших таблицах). */
    private const TONER_PDF_MAX_ROWS = 500;

    public function index(Request $request)
    {
        $days = min(90, max(7, (int) $request->get('days', 30)));

        $from = now()->subDays($days)->startOfDay();

        $opsCount = TransferOperation::query()->where('created_at', '>=', $from)->count();
        $writtenOff = (int) TransferOperation::query()
            ->where('created_at', '>=', $from)
            ->where('operation', 'written_off')
            ->sum('quantity');
        $tonerCount = TonerReading::query()->where('created_at', '>=', $from)->count();

        return SpaPage::render('Analytics/Index', compact('days', 'opsCount', 'writtenOff', 'tonerCount'));
    }

    public function runCollectToner(): \Illuminate\Http\RedirectResponse
    {
        try {
            @set_time_limit(0);
            @ini_set('max_execution_time', '0');

            $exit = Artisan::call('analytics:collect-toner');
            $output = trim(Artisan::output());

            if ($exit !== 0) {
                return redirect()
                    ->route('analytics.index')
                    ->with('analytics_script_error', 'Считывание тонера завершилось с ошибкой.');
            }

            $msg = 'Текущие уровни тонера считаны и записаны в аналитику.';
            if ($output !== '') {
                $msg .= ' '.$output;
            }

            return redirect()
                ->route('analytics.index')
                ->with('analytics_script_status', $msg);
        } catch (\Throwable $e) {
            return redirect()
                ->route('analytics.index')
                ->with('analytics_script_error', 'Ошибка считывания тонера: '.$e->getMessage());
        }
    }

    public function supplies(Request $request)
    {
        $request->validate([
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'supply' => 'nullable|exists:supplies,id',
            'operation' => 'nullable|in:keeping,at_work,written_off,disposed_of',
        ]);

        $base = TransferOperation::query()->with(TransferOperationAnalytics::suppliesEagerLoad());

        if ($request->filled('date_from')) {
            $base->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $base->whereDate('created_at', '<=', $request->date_to);
        }
        if ($request->filled('supply')) {
            $base->where('id_supply', $request->supply);
        }
        if ($request->filled('operation')) {
            $base->where('operation', $request->operation);
        }

        $perPage = PaginationPerPage::resolve($request, 40);
        $operations = (clone $base)->orderByDesc('created_at')->paginate($perPage)->withQueryString();

        $aggBase = TransferOperation::query();
        if ($request->filled('date_from')) {
            $aggBase->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $aggBase->whereDate('created_at', '<=', $request->date_to);
        }
        if ($request->filled('supply')) {
            $aggBase->where('id_supply', $request->supply);
        }

        $aggregates = [
            'keeping' => (int) (clone $aggBase)->where('operation', 'keeping')->sum('quantity'),
            'at_work' => (int) (clone $aggBase)->where('operation', 'at_work')->sum('quantity'),
            'written_off' => (int) (clone $aggBase)->where('operation', 'written_off')->sum('quantity'),
            'disposed_of' => (int) (clone $aggBase)->where('operation', 'disposed_of')->sum('quantity'),
        ];

        $supplies = Supply::with(['hardwareModel.maker'])->orderBy('id')->get();
        Supply::hydrateBucketBalancesForCollection($supplies);

        return SpaPage::render('Analytics/Supplies', [
            'operations' => $operations,
            'aggregates' => $aggregates,
            'supplies' => $supplies,
            'filters' => FilterProps::strings($request, ['date_from', 'date_to', 'supply', 'operation']),
        ]);
    }

    public function suppliesExport(Request $request): StreamedResponse|HttpResponse
    {
        $request->validate([
            'format' => 'nullable|in:csv,pdf',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'supply' => 'nullable|exists:supplies,id',
            'operation' => 'nullable|in:keeping,at_work,written_off,disposed_of',
        ]);

        $q = TransferOperation::query()->with(TransferOperationAnalytics::suppliesEagerLoad());

        if ($request->filled('date_from')) {
            $q->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $q->whereDate('created_at', '<=', $request->date_to);
        }
        if ($request->filled('supply')) {
            $q->where('id_supply', $request->supply);
        }
        if ($request->filled('operation')) {
            $q->where('operation', $request->operation);
        }

        $rows = $q->orderByDesc('created_at')->get();
        $labels = TransferOperation::OPERATIONS;

        $format = strtolower((string) $request->input('format', 'csv'));

        if ($format === 'pdf') {
            $supplyLabel = 'Все';
            if ($request->filled('supply')) {
                $sup = Supply::with('hardwareModel')->find($request->integer('supply'));
                $supplyLabel = $sup
                    ? ('#'.$sup->id.' — '.($sup->hardwareModel?->name ?? '—'))
                    : '—';
            }
            $operationLabel = 'Все';
            if ($request->filled('operation')) {
                $opCode = (string) $request->input('operation');
                $operationLabel = $labels[$opCode] ?? $opCode;
            }

            $filters = [
                'date_from' => $request->filled('date_from')
                    ? Carbon::parse((string) $request->input('date_from'))->format('d.m.Y')
                    : '—',
                'date_to' => $request->filled('date_to')
                    ? Carbon::parse((string) $request->input('date_to'))->format('d.m.Y')
                    : '—',
                'supply' => $supplyLabel,
                'operation' => $operationLabel,
            ];

            $pdf = Pdf::loadView('reports.analytics_supplies_pdf', [
                'operations' => $rows,
                'labels' => $labels,
                'filters' => $filters,
                'generatedAt' => now()->format('d.m.Y H:i'),
            ])->setPaper('a4', 'landscape');

            $filename = Lang::get('reports.filename.analytics_supplies').'_'.date('Y-m-d_His').'.pdf';

            return $pdf->download($filename);
        }

        $filename = Lang::get('reports.filename.analytics_supplies').'_'.date('Y-m-d_His').'.csv';

        return Response::stream(function () use ($rows) {
            $csv = CsvExcelExport::fromStream(CsvExcelExport::openStream());
            $csv->writeRow(Lang::get('reports.csv.supplies'));
            foreach ($rows as $op) {
                $csv->writeRow(TransferOperationAnalytics::exportRow($op));
            }
        }, 200, CsvExcelExport::downloadHeaders($filename));
    }

    public function metrics(Request $request)
    {
        $request->validate([
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'device_id' => 'nullable|exists:devices,id',
            'cabinet_id' => 'nullable|exists:cabinets,id',
        ]);

        $tz = config('app.timezone');
        if ($request->filled('date_from') || $request->filled('date_to')) {
            $dateFrom = $request->filled('date_from')
                ? Carbon::parse($request->date_from, $tz)->startOfDay()
                : null;
            $dateTo = $request->filled('date_to')
                ? Carbon::parse($request->date_to, $tz)->endOfDay()
                : null;
        } else {
            $dateTo = now($tz)->endOfDay();
            $dateFrom = now($tz)->copy()->subDays(30)->startOfDay();
        }

        $deviceId = $request->filled('device_id') ? $request->integer('device_id') : null;
        $cabinetId = $request->filled('cabinet_id') ? $request->integer('cabinet_id') : null;

        $service = app(AnalyticsPeriodMetrics::class);

        $devicesQuery = Device::query()
            ->with(['hardwareModel.maker', 'cabinet'])
            ->withFilledIp()
            ->notArchived()
            ->orderedByCabinet();

        if ($cabinetId !== null) {
            $devicesQuery->where('devices.id_cabinet', $cabinetId);
        }

        $devices = $devicesQuery->get();
        $cabinets = Cabinet::query()->orderBy('name')->get(['id', 'name']);

        $dateFromStr = $dateFrom?->format('Y-m-d');
        $dateToStr = $dateTo?->format('Y-m-d');

        return SpaPage::render('Analytics/Metrics', [
            'pagesByDevice' => $service->pagesByDevice($dateFrom, $dateTo, $deviceId, $cabinetId),
            'cartridgeTotals' => $service->cartridgeTotals($dateFrom, $dateTo, $deviceId, $cabinetId),
            'cartridgeBySupply' => $service->cartridgeBySupply($dateFrom, $dateTo, $deviceId, $cabinetId),
            'devices' => $devices,
            'cabinets' => $cabinets,
            'dateFrom' => $dateFromStr,
            'dateTo' => $dateToStr,
            'filters' => [
                'date_from' => $dateFromStr ?? '',
                'date_to' => $dateToStr ?? '',
                'device_id' => $request->filled('device_id') ? (string) $request->input('device_id') : '',
                'cabinet_id' => $request->filled('cabinet_id') ? (string) $request->input('cabinet_id') : '',
            ],
        ]);
    }

    public function availability(Request $request)
    {
        $request->validate([
            'history_date_from' => 'nullable|date',
            'history_date_to' => 'nullable|date|after_or_equal:history_date_from',
            'forecast_months' => 'nullable|integer|min:1|max:24',
            'supply_id' => 'nullable|exists:supplies,id',
            'chart_supply_id' => 'nullable|exists:supplies,id',
            'type_id' => 'nullable|exists:types,id',
            'device_id' => 'nullable|exists:devices,id',
            'cabinet_id' => 'nullable|exists:cabinets,id',
            'q' => 'nullable|string|max:255',
            'sort' => 'nullable|string|in:type,current_balance,avg_monthly,forecast_consumption,projected_balance,coverage_months',
            'dir' => 'nullable|in:asc,desc',
            'page' => 'nullable|integer|min:1',
        ]);

        $tz = config('app.timezone');
        $historyTo = $request->filled('history_date_to')
            ? Carbon::parse((string) $request->input('history_date_to'), $tz)->endOfDay()
            : now($tz)->endOfDay();
        $historyFrom = $request->filled('history_date_from')
            ? Carbon::parse((string) $request->input('history_date_from'), $tz)->startOfDay()
            : now($tz)->copy()->subMonths(6)->startOfDay();

        $sort = (string) $request->input('sort', 'projected_balance');
        $dir = strtolower((string) $request->input('dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        $allowedSort = ['type', 'current_balance', 'avg_monthly', 'forecast_consumption', 'projected_balance', 'coverage_months'];
        if (! in_array($sort, $allowedSort, true)) {
            $sort = 'projected_balance';
        }

        $filters = [
            'history_date_from' => $historyFrom->format('Y-m-d'),
            'history_date_to' => $historyTo->format('Y-m-d'),
            'forecast_months' => (int) $request->integer('forecast_months', 1),
            'supply_id' => $request->filled('supply_id') ? $request->integer('supply_id') : null,
            'chart_supply_id' => $request->filled('chart_supply_id') ? $request->integer('chart_supply_id') : null,
            'type_id' => $request->filled('type_id') ? $request->integer('type_id') : null,
            'device_id' => $request->filled('device_id') ? $request->integer('device_id') : null,
            'cabinet_id' => $request->filled('cabinet_id') ? $request->integer('cabinet_id') : null,
            'q' => trim((string) $request->input('q', '')),
            'sort' => $sort,
            'dir' => $dir,
        ];

        $payload = app(AnalyticsAvailabilityService::class)->build($filters);

        $payload['filters'] = FilterProps::strings($request, [
            'history_date_from', 'history_date_to', 'forecast_months',
            'supply_id', 'chart_supply_id', 'type_id', 'device_id', 'cabinet_id', 'q',
            'sort', 'dir',
        ], [
            'history_date_from' => $historyFrom->format('Y-m-d'),
            'history_date_to' => $historyTo->format('Y-m-d'),
            'forecast_months' => (string) $filters['forecast_months'],
            'sort' => 'projected_balance',
            'dir' => 'asc',
        ]);

        $perPage = PaginationPerPage::resolve($request, 10);
        $page = (int) $request->integer('page', 1);
        $allRows = is_array($payload['table'] ?? null) ? $payload['table'] : [];
        $total = count($allRows);
        $offset = max(0, ($page - 1) * $perPage);
        $slice = array_slice($allRows, $offset, $perPage);

        $query = $request->query();
        unset($query['page']);

        $payload['table'] = new LengthAwarePaginator(
            $slice,
            $total,
            $perPage,
            $page,
            ['path' => $request->url()]
        );
        if ($query !== []) {
            $payload['table']->appends($query);
        }

        return SpaPage::render('Analytics/Availability', $payload);
    }

    public function employees(Request $request)
    {
        $request->validate([
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'user_id' => 'nullable|integer|exists:users,id',
            'q' => 'nullable|string|max:255',
            'sort' => 'nullable|string|in:name,completed_count,avg_seconds,returned_count',
            'dir' => 'nullable|in:asc,desc',
            'page' => 'nullable|integer|min:1',
        ]);

        $filters = [
            'date_from' => $request->filled('date_from') ? (string) $request->input('date_from') : '',
            'date_to' => $request->filled('date_to') ? (string) $request->input('date_to') : '',
            'user_id' => $request->filled('user_id') ? (string) $request->integer('user_id') : '',
            'q' => trim((string) $request->input('q', '')),
            'sort' => (string) $request->input('sort', 'completed_count'),
            'dir' => strtolower((string) $request->input('dir', 'desc')) === 'asc' ? 'asc' : 'desc',
        ];

        $payload = app(AnalyticsEmployeeStatsService::class)->build($filters);

        $payload['filters'] = FilterProps::strings($request, [
            'date_from', 'date_to', 'user_id', 'q', 'sort', 'dir',
        ], [
            'sort' => 'completed_count',
            'dir' => 'desc',
        ]);

        $perPage = PaginationPerPage::resolve($request, 25);
        $page = (int) $request->integer('page', 1);
        $allRows = $payload['rows'];
        $total = count($allRows);
        $offset = max(0, ($page - 1) * $perPage);
        $slice = array_slice($allRows, $offset, $perPage);

        $query = $request->query();
        unset($query['page']);

        $payload['rows'] = new LengthAwarePaginator(
            $slice,
            $total,
            $perPage,
            $page,
            ['path' => $request->url()]
        );
        if ($query !== []) {
            $payload['rows']->appends($query);
        }

        return SpaPage::render('Analytics/Employees', $payload);
    }

    public function applications(Request $request)
    {
        $request->validate([
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'status' => 'nullable|string|in:'.implode(',', Application::STATUSES),
            'work_type' => 'nullable|string|max:100',
            'initiator' => 'nullable|string|max:255',
            'q' => 'nullable|string|max:255',
            'sort' => 'nullable|string|in:name,total_count,print_count,service_count,other_count,requests_per_week,last_date',
            'dir' => 'nullable|in:asc,desc',
            'page' => 'nullable|integer|min:1',
        ]);

        $payload = app(AnalyticsApplicationStatsService::class)->build($this->applicationsFilterInput($request));

        $payload['filters'] = FilterProps::strings($request, [
            'date_from', 'date_to', 'status', 'work_type', 'initiator', 'q', 'sort', 'dir',
        ], [
            'sort' => 'total_count',
            'dir' => 'desc',
        ]);

        $perPage = PaginationPerPage::resolve($request, 25);
        $page = (int) $request->integer('page', 1);
        $allRows = $payload['rows'];
        $total = count($allRows);
        $offset = max(0, ($page - 1) * $perPage);
        $slice = array_slice($allRows, $offset, $perPage);

        $query = $request->query();
        unset($query['page']);

        $payload['rows'] = new LengthAwarePaginator(
            $slice,
            $total,
            $perPage,
            $page,
            ['path' => $request->url()]
        );
        if ($query !== []) {
            $payload['rows']->appends($query);
        }

        return SpaPage::render('Analytics/Applications', $payload);
    }

    public function applicationsExport(Request $request): StreamedResponse|HttpResponse
    {
        $request->validate([
            'format' => 'nullable|in:csv,pdf',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'status' => 'nullable|string|in:'.implode(',', Application::STATUSES),
            'work_type' => 'nullable|string|max:100',
            'initiator' => 'nullable|string|max:255',
            'q' => 'nullable|string|max:255',
            'sort' => 'nullable|string|in:name,total_count,print_count,service_count,other_count,requests_per_week,last_date',
            'dir' => 'nullable|in:asc,desc',
        ]);

        $payload = app(AnalyticsApplicationStatsService::class)->build($this->applicationsFilterInput($request));
        $rows = $payload['rows'];
        $summary = $payload['summary'];
        $format = strtolower((string) $request->input('format', 'csv'));

        if ($format === 'pdf') {
            $filterLabels = $this->applicationsExportFilterLabels($request, $payload);
            $pdf = Pdf::loadView('reports.analytics_applications_pdf', [
                'rows' => $rows,
                'summary' => $summary,
                'filters' => $filterLabels,
                'generatedAt' => now()->format('d.m.Y H:i'),
            ])->setPaper('a4', 'landscape');

            $filename = Lang::get('reports.filename.analytics_applications').'_'.date('Y-m-d_His').'.pdf';

            return $pdf->download($filename);
        }

        $filename = Lang::get('reports.filename.analytics_applications').'_'.date('Y-m-d_His').'.csv';

        return Response::stream(function () use ($rows) {
            $csv = CsvExcelExport::fromStream(CsvExcelExport::openStream());
            $csv->writeRow(Lang::get('reports.csv.analytics_applications'));
            foreach ($rows as $row) {
                $csv->writeRow([
                    CsvExcelExport::textCell($row['initiator'] ?? ''),
                    (string) ($row['total_count'] ?? 0),
                    (string) ($row['print_count'] ?? 0),
                    (string) ($row['service_count'] ?? 0),
                    (string) ($row['other_count'] ?? 0),
                    (string) ($row['requests_per_week'] ?? 0),
                    CsvExcelExport::textCell($row['last_date_label'] ?? ''),
                ]);
            }
        }, 200, CsvExcelExport::downloadHeaders($filename));
    }

    /**
     * @return array<string, string>
     */
    private function applicationsFilterInput(Request $request): array
    {
        return [
            'date_from' => $request->filled('date_from') ? (string) $request->input('date_from') : '',
            'date_to' => $request->filled('date_to') ? (string) $request->input('date_to') : '',
            'status' => trim((string) $request->input('status', '')),
            'work_type' => trim((string) $request->input('work_type', '')),
            'initiator' => trim((string) $request->input('initiator', '')),
            'q' => trim((string) $request->input('q', '')),
            'sort' => (string) $request->input('sort', 'total_count'),
            'dir' => strtolower((string) $request->input('dir', 'desc')) === 'asc' ? 'asc' : 'desc',
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, string>
     */
    private function applicationsExportFilterLabels(Request $request, array $payload): array
    {
        $dateFrom = $payload['dateFrom'] ?? '';
        $dateTo = $payload['dateTo'] ?? '';

        $statusLabel = 'Все';
        if ($request->filled('status')) {
            $status = (string) $request->input('status');
            $statusLabel = Application::STATUS_LABELS[$status] ?? $status;
        }

        $workTypeLabel = 'Все';
        if ($request->filled('work_type')) {
            $workType = (string) $request->input('work_type');
            $workTypeLabel = match ($workType) {
                ExternalRequestWorkType::LABEL_PRINT => ExternalRequestWorkType::LABEL_PRINT,
                ExternalRequestWorkType::LABEL_PRINTER_SERVICE => ExternalRequestWorkType::LABEL_PRINTER_SERVICE,
                ApplicationAnalyticsPresenter::CATEGORY_OTHER => 'Прочее',
                default => $workType,
            };
        }

        return [
            'date_from' => $dateFrom !== '' ? Carbon::parse($dateFrom)->format('d.m.Y') : '—',
            'date_to' => $dateTo !== '' ? Carbon::parse($dateTo)->format('d.m.Y') : '—',
            'status' => $statusLabel,
            'work_type' => $workTypeLabel,
            'initiator' => $request->filled('initiator') ? (string) $request->input('initiator') : 'Все',
            'q' => $request->filled('q') ? (string) $request->input('q') : '—',
        ];
    }

    public function toner(Request $request)
    {
        $request->validate([
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'device_id' => 'nullable|exists:devices,id',
        ]);

        $perPage = PaginationPerPage::resolve($request, 40);
        $readings = $this->tonerReadingsFilteredQuery($request)->paginate($perPage)->withQueryString();

        $devices = Device::query()
            ->with(['hardwareModel.maker', 'cabinet'])
            ->withFilledIp()
            ->notArchived()
            ->orderedByCabinet()
            ->get();

        return SpaPage::render('Analytics/Toner', [
            'readings' => $readings,
            'devices' => $devices,
            'filters' => FilterProps::strings($request, ['date_from', 'date_to', 'device_id']),
        ]);
    }

    public function tonerExport(Request $request): StreamedResponse|HttpResponse
    {
        $request->validate([
            'format' => 'nullable|in:csv,pdf',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
            'device_id' => 'nullable|exists:devices,id',
        ]);

        $query = $this->tonerReadingsFilteredQuery($request);
        $format = strtolower((string) $request->input('format', 'csv'));

        if ($format === 'pdf') {
            @ini_set('memory_limit', '512M');

            $totalCount = (clone $query)->count();
            $rows = (clone $query)->limit(self::TONER_PDF_MAX_ROWS)->get();
            $truncated = $totalCount > $rows->count();

            $deviceLabel = 'Все';
            if ($request->filled('device_id')) {
                $device = Device::with(['hardwareModel', 'cabinet'])->find($request->integer('device_id'));
                if ($device) {
                    $cabinet = $device->cabinet?->name ?? '—';
                    $model = $device->hardwareModel?->name ?? '—';
                    $deviceLabel = "инв. {$device->inv}, {$model} ({$device->ip}) — {$cabinet}";
                }
            }

            $filters = [
                'date_from' => $request->filled('date_from')
                    ? Carbon::parse((string) $request->input('date_from'))->format('d.m.Y')
                    : '—',
                'date_to' => $request->filled('date_to')
                    ? Carbon::parse((string) $request->input('date_to'))->format('d.m.Y')
                    : '—',
                'device' => $deviceLabel,
            ];

            $pdf = Pdf::loadView('reports.analytics_toner_pdf', [
                'readings' => $rows,
                'filters' => $filters,
                'generatedAt' => now()->format('d.m.Y H:i'),
                'truncated' => $truncated,
                'totalCount' => $totalCount,
                'includedCount' => $rows->count(),
            ])->setPaper('a4', 'landscape');

            $filename = Lang::get('reports.filename.analytics_toner').'_'.date('Y-m-d_His').'.pdf';

            return $pdf->download($filename);
        }

        $rows = $query->get();
        $filename = Lang::get('reports.filename.analytics_toner').'_'.date('Y-m-d_His').'.csv';

        return Response::stream(function () use ($rows) {
            $csv = CsvExcelExport::fromStream(CsvExcelExport::openStream());
            $csv->writeRow(Lang::get('reports.csv.toner'));
            foreach ($rows as $r) {
                [$pollError, $warnings] = self::tonerLevelsCsvColumns(
                    is_array($r->levels) ? $r->levels : null
                );
                $csv->writeRow([
                    CsvExcelExport::dateCell($r->created_at, true),
                    CsvExcelExport::textCell($r->device?->inv),
                    CsvExcelExport::textCell($r->ip ?? ''),
                    CsvExcelExport::textCell($r->model_label ?? ''),
                    CsvExcelExport::textCell($r->summary ?? ''),
                    $r->pages_printed_resolved !== null ? (string) $r->pages_printed_resolved : '',
                    CsvExcelExport::textCell($pollError),
                    CsvExcelExport::textCell($warnings),
                ]);
            }
        }, 200, CsvExcelExport::downloadHeaders($filename));
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<TonerReading>
     */
    private function tonerReadingsFilteredQuery(Request $request)
    {
        $q = TonerReading::query()->with('device.hardwareModel');

        if ($request->filled('date_from')) {
            $q->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $q->whereDate('created_at', '<=', $request->date_to);
        }
        if ($request->filled('device_id')) {
            $q->where('device_id', $request->device_id);
        }

        return $q->orderByDesc('created_at');
    }

    /**
     * Человекочитаемые поля вместо JSON: ошибка опроса и предупреждения устройства.
     *
     * @param  array<string, mixed>|null  $levels
     * @return array{0: string, 1: string}
     */
    private static function tonerLevelsCsvColumns(?array $levels): array
    {
        if ($levels === null) {
            return ['', ''];
        }

        $errorRaw = $levels['error'] ?? null;
        $pollError = is_string($errorRaw) ? trim($errorRaw) : '';

        $descriptions = [];
        $deviceErrors = $levels['device_errors'] ?? [];
        if (is_array($deviceErrors)) {
            foreach ($deviceErrors as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $desc = trim((string) ($item['description'] ?? ''));
                if ($desc !== '') {
                    $descriptions[] = $desc;

                    continue;
                }
                $code = trim((string) ($item['code'] ?? ''));
                if ($code !== '') {
                    $descriptions[] = $code;
                }
            }
        }

        $warnings = implode('; ', array_values(array_unique($descriptions)));

        return [$pollError, $warnings];
    }

    /**
     * Графики: операции по расходникам модели устройства и динамика уровня тонера (данные для Chart.js).
     */
    public function charts(Request $request)
    {
        $request->validate([
            'device_id' => 'nullable|exists:devices,id',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
        ]);

        $tz = config('app.timezone');
        $dateFrom = $request->filled('date_from')
            ? Carbon::parse($request->date_from, $tz)->startOfDay()
            : now($tz)->copy()->subDays(30)->startOfDay();
        $dateTo = $request->filled('date_to')
            ? Carbon::parse($request->date_to, $tz)->endOfDay()
            : now($tz)->endOfDay();

        $devices = Device::query()
            ->with(['hardwareModel.maker', 'cabinet'])
            ->withFilledIp()
            ->notArchived()
            ->orderedByCabinet()
            ->get();

        $deviceId = $request->input('device_id');
        $device = $deviceId ? Device::query()->with(['hardwareModel', 'cabinet'])->find((int) $deviceId) : null;

        $suppliesChart = null;
        $tonerChart = null;

        if ($device !== null) {
            // Модель устройства ≠ модель расходника; берём совместимые через pivot (как Device::compatibleSupplies).
            $supplyIds = $device->compatibleSupplies()
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $ops = TransferOperation::query()
                ->whereIn('id_supply', $supplyIds)
                ->whereBetween('created_at', [$dateFrom, $dateTo])
                ->orderBy('created_at')
                ->get(['created_at', 'operation', 'quantity']);

            $byDayOp = [];
            foreach ($ops as $op) {
                $day = $op->created_at->format('Y-m-d');
                if (! isset($byDayOp[$day])) {
                    $byDayOp[$day] = [];
                }
                $byDayOp[$day][$op->operation] = ($byDayOp[$day][$op->operation] ?? 0) + (int) $op->quantity;
            }
            ksort($byDayOp);

            $categories = array_map(
                fn (string $d) => Carbon::parse($d)->format('d.m.Y'),
                array_keys($byDayOp)
            );
            $dayKeys = array_keys($byDayOp);

            $barColors = ['#4299e1', '#48bb78', '#ed8936', '#9f7aea'];
            $opOrder = ['keeping', 'at_work', 'written_off', 'disposed_of'];
            $barDatasets = [];
            foreach ($opOrder as $i => $opKey) {
                $row = [];
                foreach ($dayKeys as $d) {
                    $row[] = (int) ($byDayOp[$d][$opKey] ?? 0);
                }
                if (array_sum($row) > 0) {
                    $barDatasets[] = [
                        'label' => TransferOperation::OPERATIONS[$opKey] ?? $opKey,
                        'data' => $row,
                        'backgroundColor' => $barColors[$i % count($barColors)],
                    ];
                }
            }

            if ($categories !== [] && $barDatasets !== []) {
                $suppliesChart = [
                    'title' => 'Движение расходников по модели устройства',
                    'subtitle' => 'Инв. '.$device->inv.' — '.$dateFrom->format('d.m.Y').' — '.$dateTo->format('d.m.Y'),
                    'labels' => $categories,
                    'datasets' => $barDatasets,
                    'stacked' => true,
                ];
            } else {
                $suppliesChart = [
                    'title' => 'Движение расходников по модели устройства',
                    'subtitle' => 'Нет операций за выбранный период',
                    'labels' => ['—'],
                    'datasets' => [
                        ['label' => '—', 'data' => [0], 'backgroundColor' => '#cbd5e0'],
                    ],
                    'stacked' => true,
                ];
            }

            $readings = TonerReading::query()
                ->where('device_id', $device->id)
                ->whereBetween('created_at', [$dateFrom, $dateTo])
                ->orderBy('created_at')
                ->get();

            $timeFmt = 'd.m.Y H:i';

            $labels = [];
            $seriesC = [];
            $seriesM = [];
            $seriesY = [];
            $seriesK = [];
            $hasC = $hasM = $hasY = $hasK = false;

            foreach ($readings as $r) {
                $labels[] = $r->created_at?->format($timeFmt) ?? '—';
                $p = AnalyticsChartData::parseTonerPercents($r->levels, $r->summary);
                $vC = $p['C'];
                $vM = $p['M'];
                $vY = $p['Y'];
                $vK = $p['K'];
                $seriesC[] = $vC;
                $seriesM[] = $vM;
                $seriesY[] = $vY;
                $seriesK[] = $vK;
                if ($vC !== null) {
                    $hasC = true;
                }
                if ($vM !== null) {
                    $hasM = true;
                }
                if ($vY !== null) {
                    $hasY = true;
                }
                if ($vK !== null) {
                    $hasK = true;
                }
            }

            $palette = ['#00b4d8', '#e11d8f', '#f4d35e', '#1a1a1a'];
            $pi = 0;

            if ($labels !== [] && ($hasC || $hasM || $hasY || $hasK)) {
                $lineDatasets = [];
                if ($hasC) {
                    $lineDatasets[] = [
                        'label' => 'Cyan',
                        'data' => array_map(fn ($v) => $v ?? null, $seriesC),
                        'borderColor' => $palette[$pi++],
                        'backgroundColor' => 'transparent',
                        'tension' => 0.35,
                    ];
                }
                if ($hasM) {
                    $lineDatasets[] = [
                        'label' => 'Magenta',
                        'data' => array_map(fn ($v) => $v ?? null, $seriesM),
                        'borderColor' => $palette[$pi++],
                        'backgroundColor' => 'transparent',
                        'tension' => 0.35,
                    ];
                }
                if ($hasY) {
                    $lineDatasets[] = [
                        'label' => 'Yellow',
                        'data' => array_map(fn ($v) => $v ?? null, $seriesY),
                        'borderColor' => $palette[$pi++],
                        'backgroundColor' => 'transparent',
                        'tension' => 0.35,
                    ];
                }
                if ($hasK) {
                    $lineDatasets[] = [
                        'label' => 'Black',
                        'data' => array_map(fn ($v) => $v ?? null, $seriesK),
                        'borderColor' => $palette[$pi++],
                        'backgroundColor' => 'transparent',
                        'tension' => 0.35,
                    ];
                }
                $tonerChart = [
                    'title' => 'Уровень тонера, %',
                    'subtitle' => 'Инв. '.$device->inv.' — '.$dateFrom->format('d.m.Y').' — '.$dateTo->format('d.m.Y'),
                    'labels' => $labels,
                    'datasets' => $lineDatasets,
                ];
            } else {
                $tonerChart = [
                    'title' => 'Уровень тонера, %',
                    'subtitle' => 'Нет снимков за период или не удалось извлечь проценты',
                    'labels' => ['—'],
                    'datasets' => [
                        [
                            'label' => '—',
                            'data' => [null],
                            'borderColor' => '#cbd5e0',
                            'backgroundColor' => 'transparent',
                            'tension' => 0.35,
                        ],
                    ],
                ];
            }
        }

        $devicePayload = $device ? [
            'id' => $device->id,
            'inv' => $device->inv,
            'ip' => $device->ip,
            'cabinet_name' => $device->cabinet?->name,
            'model_name' => $device->hardwareModel?->name,
        ] : null;

        $devicesPayload = $devices->map(fn (Device $d) => [
            'id' => $d->id,
            'inv' => $d->inv,
            'ip' => $d->ip,
            'cabinet_name' => $d->cabinet?->name,
            'model_name' => $d->hardwareModel?->name,
        ])->values()->all();

        $filtersOut = array_filter([
            'device_id' => $device?->id,
            'date_from' => $request->filled('date_from') ? (string) $request->input('date_from') : null,
            'date_to' => $request->filled('date_to') ? (string) $request->input('date_to') : null,
        ], fn ($v) => $v !== null && $v !== '');

        return SpaPage::render('Analytics/Charts', [
            'devices' => $devicesPayload,
            'device' => $devicePayload,
            'dateFrom' => $dateFrom->format('Y-m-d'),
            'dateTo' => $dateTo->format('Y-m-d'),
            'suppliesChart' => $suppliesChart,
            'tonerChart' => $tonerChart,
            'filters' => $filtersOut,
        ]);
    }
}
