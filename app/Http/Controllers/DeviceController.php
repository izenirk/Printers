<?php

namespace App\Http\Controllers;

use App\Models\Cabinet;
use App\Models\Device;
use App\Models\Maker;
use App\Models\Supply;
use App\Models\Type;
use App\Services\DeviceRestoreService;
use App\Support\CsvExcelExport;
use App\Support\FilterProps;
use App\Support\PaginationPerPage;
use App\Support\SpaPage;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Response;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Список/карточки устройств, отчёты PDF, CRUD и архив (часть действий только для senior). */
class DeviceController extends Controller
{
    public function index(Request $request)
    {
        $query = Device::query()->with(['cabinet', 'hardwareModel.maker', 'hardwareModel.type'])->notArchived();

        if ($request->filled('search_inv')) {
            $query->where('inv', 'like', '%'.$request->search_inv.'%');
        }
        if ($request->filled('search_serial')) {
            $query->where('serial_number', 'like', '%'.$request->search_serial.'%');
        }
        if ($request->filled('filter_model')) {
            $query->where('id_model', $request->filter_model);
        }
        if ($request->filled('filter_maker')) {
            $query->whereHas('hardwareModel', fn ($q) => $q->where('id_maker', $request->filter_maker));
        }
        if ($request->filled('filter_cabinet')) {
            $query->where('id_cabinet', $request->filter_cabinet);
        }
        if ($request->filled('filter_status_transfer')) {
            $query->where('status_transfer', $request->filter_status_transfer);
        }
        if ($request->filled('filter_status_work')) {
            $query->where('status_work', $request->filter_status_work);
        }
        if ($request->filled('filter_type')) {
            $query->whereHas('hardwareModel', fn ($q) => $q->where('id_type', $request->filter_type));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('devices.created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('devices.created_at', '<=', $request->date_to);
        }

        $sort = $request->get('sort', 'inv');
        $dir = strtolower($request->get('dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        $allowedSort = ['inv', 'serial_number', 'ip', 'status_transfer', 'status_work', 'created_at', 'model', 'maker', 'type', 'cabinet'];
        if (in_array($sort, $allowedSort)) {
            if (in_array($sort, ['model', 'maker', 'type', 'cabinet'])) {
                $query->leftJoin('hardware_models', 'devices.id_model', '=', 'hardware_models.id')
                    ->select('devices.*');
                if ($sort === 'model') {
                    $query->orderBy('hardware_models.name', $dir);
                } elseif ($sort === 'maker') {
                    $query->leftJoin('makers', 'hardware_models.id_maker', '=', 'makers.id')
                        ->orderBy('makers.name', $dir);
                } elseif ($sort === 'type') {
                    $query->leftJoin('types', 'hardware_models.id_type', '=', 'types.id')
                        ->orderBy('types.name', $dir);
                } else {
                    $query->leftJoin('cabinets', 'devices.id_cabinet', '=', 'cabinets.id')
                        ->orderBy('cabinets.name', $dir);
                }
            } else {
                $query->orderBy('devices.'.$sort, $dir);
            }
        } else {
            $query->orderBy('devices.inv', 'asc');
        }

        $perPage = PaginationPerPage::resolve($request, 10);
        $devices = $query->paginate($perPage)->withQueryString()->through(function (Device $d) {
            return [
                'id' => $d->id,
                'inv' => $d->inv,
                'serial_number' => $d->serial_number,
                'ip' => $d->ip,
                'status_transfer' => $d->status_transfer,
                'status_work' => $d->status_work,
                'status_transfer_label' => $d->statusTransferLabel(),
                'status_work_label' => $d->statusWorkLabel(),
                'hardware_model' => $d->hardwareModel ? [
                    'name' => $d->hardwareModel->name,
                    'maker_name' => $d->hardwareModel->maker?->name,
                    'type_name' => $d->hardwareModel->type?->name,
                ] : null,
                'cabinet' => $d->cabinet?->only(['id', 'name']),
            ];
        });

        $makers = Maker::orderBy('name')->get();
        $types = Type::where('category', Type::CATEGORY_DEVICE)->orderBy('name')->get();
        $cabinets = Cabinet::orderBy('name')->get();
        $models = \App\Models\HardwareModel::with('maker', 'type')
            ->whereHas('type', fn ($q) => $q->where('category', Type::CATEGORY_DEVICE))
            ->orderBy('name')->get();

        $deviceFilterHints = Device::query()
            ->notArchived()
            ->select('id_model', 'id_cabinet')
            ->get()
            ->map(fn (Device $d) => [
                'm' => (int) $d->id_model,
                'c' => (int) $d->id_cabinet,
            ]);

        return SpaPage::render('Devices/Index', [
            'devices' => $devices,
            'makers' => $makers,
            'types' => $types,
            'cabinets' => $cabinets,
            'models' => $models,
            'deviceFilterHints' => $deviceFilterHints,
            'filters' => FilterProps::strings($request, [
                'search_inv', 'search_serial', 'filter_model', 'filter_maker', 'filter_cabinet',
                'filter_status_transfer', 'filter_status_work', 'filter_type', 'sort', 'dir',
                'date_from', 'date_to',
            ], [
                'sort' => 'inv',
                'dir' => 'asc',
            ]),
        ]);
    }

    /**
     * Расходные материалы, совместимые с моделью устройства (модель устройства + связанные модели из справочника).
     */
    public function compatibleSupplies(Device $device): JsonResponse
    {
        $device->loadMissing(['hardwareModel.maker', 'hardwareModel.type', 'applications.user']);
        if ($device->archived_at !== null) {
            abort(404);
        }

        /** @var \Illuminate\Support\Collection<int, Supply> $supplies */
        $supplies = $device->compatibleSupplies();
        $supplies->load(['hardwareModel.maker', 'hardwareModel.type']);
        Supply::hydrateBucketBalancesForCollection($supplies);

        $applicationsHistory = $device->relatedApplicationsQuery()
            ->with('user')
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(function ($a) {
                return [
                    'id' => $a->id,
                    'external_id' => $a->external_id,
                    'status' => $a->status,
                    'status_label' => $a->statusLabel(),
                    'date_report' => $a->date_report ? Carbon::parse((string) $a->date_report)->format('d.m.Y') : null,
                    'created_at' => $a->created_at?->format('d.m.Y'),
                    'completed_at' => $a->updated_at?->format('d.m.Y'),
                    'user_name' => $a->user?->full_name ?? $a->user?->login ?? null,
                    'completion_comment' => $a->completion_comment,
                ];
            })
            ->values();

        return response()->json([
            'device' => [
                'id' => $device->id,
                'inv' => $device->inv,
                'serial_number' => $device->serial_number,
                'model_name' => $device->hardwareModel?->name,
                'maker_name' => $device->hardwareModel?->maker?->name,
            ],
            'supplies' => $supplies->map(function (Supply $s) {
                return [
                    'id' => $s->id,
                    'model_name' => $s->hardwareModel?->name ?? '—',
                    'maker_name' => $s->hardwareModel?->maker?->name ?? '—',
                    'type_name' => $s->hardwareModel?->type?->name ?? '—',
                    'quanity' => $s->quanity,
                    'quanity_at_work' => $s->quanity_at_work,
                    'quanity_written_off' => $s->quanity_written_off,
                    'quanity_disposed_of' => $s->quanity_disposed_of,
                    'status_transfer' => $s->status_transfer,
                    'status_transfer_label' => $s->statusTransferLabel(),
                ];
            })->values(),
            'applications_history' => $applicationsHistory,
        ]);
    }

    public function report(Request $request): StreamedResponse|HttpResponse
    {
        $request->validate([
            'format' => 'nullable|in:csv,pdf',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
        ]);

        $query = Device::query()->with(['cabinet', 'hardwareModel.maker', 'hardwareModel.type']);
        $query->notArchived();

        if ($request->filled('filter_model')) {
            $query->where('id_model', $request->filter_model);
        }
        if ($request->filled('filter_maker')) {
            $query->whereHas('hardwareModel', fn ($q) => $q->where('id_maker', $request->filter_maker));
        }
        if ($request->filled('filter_cabinet')) {
            $query->where('id_cabinet', $request->filter_cabinet);
        }
        if ($request->filled('filter_status_transfer')) {
            $query->where('status_transfer', $request->filter_status_transfer);
        }
        if ($request->filled('filter_status_work')) {
            $query->where('status_work', $request->filter_status_work);
        }
        if ($request->filled('filter_type')) {
            $query->whereHas('hardwareModel', fn ($q) => $q->where('id_type', $request->filter_type));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $format = strtolower((string) $request->input('format', 'csv'));

        $query->orderBy('inv');

        if ($format === 'pdf') {
            $devices = $query->get();
            $filters = [
                'model' => $request->filled('filter_model') ? (string) $request->input('filter_model') : 'Все',
                'maker' => $request->filled('filter_maker') ? (string) $request->input('filter_maker') : 'Все',
                'cabinet' => $request->filled('filter_cabinet') ? (string) $request->input('filter_cabinet') : 'Все',
                'status_transfer' => $request->filled('filter_status_transfer') ? (string) $request->input('filter_status_transfer') : 'Все',
                'status_work' => $request->filled('filter_status_work') ? (string) $request->input('filter_status_work') : 'Все',
                'type' => $request->filled('filter_type') ? (string) $request->input('filter_type') : 'Все',
                'date_from' => $request->filled('date_from') ? Carbon::parse((string) $request->input('date_from'))->format('d.m.Y') : '—',
                'date_to' => $request->filled('date_to') ? Carbon::parse((string) $request->input('date_to'))->format('d.m.Y') : '—',
            ];

            $pdf = Pdf::loadView('reports.devices_pdf', [
                'devices' => $devices,
                'filters' => $filters,
                'generatedAt' => now()->format('d.m.Y'),
            ])->setPaper('a4', 'landscape');

            $filename = Lang::get('reports.filename.devices').'_'.date('Y-m-d_His').'.pdf';

            return $pdf->download($filename);
        }

        $filename = Lang::get('reports.filename.devices').'_'.date('Y-m-d_His').'.csv';

        return Response::stream(function () use ($query) {
            $csv = CsvExcelExport::fromStream(CsvExcelExport::openStream());
            $csv->writeRow(Lang::get('reports.csv.devices'));
            $query->chunk(100, function ($devices) use ($csv) {
                foreach ($devices as $d) {
                    $csv->writeRow([
                        CsvExcelExport::textCell($d->inv),
                        CsvExcelExport::textCell($d->serial_number),
                        CsvExcelExport::textCell($d->ip ?? ''),
                        CsvExcelExport::textCell($d->hardwareModel?->name ?? ''),
                        CsvExcelExport::textCell($d->hardwareModel?->maker?->name ?? ''),
                        CsvExcelExport::textCell($d->hardwareModel?->type?->name ?? ''),
                        CsvExcelExport::textCell($d->cabinet?->name ?? ''),
                        CsvExcelExport::textCell($d->statusTransferLabel()),
                        CsvExcelExport::textCell($d->statusWorkLabel()),
                        CsvExcelExport::textCell($d->suppliesReportSummary()),
                    ]);
                }
            });
        }, 200, CsvExcelExport::downloadHeaders($filename));
    }

    public function create()
    {
        $cabinets = Cabinet::orderBy('name')->get();
        $models = \App\Models\HardwareModel::with('maker', 'type')
            ->whereHas('type', fn ($q) => $q->where('category', Type::CATEGORY_DEVICE))
            ->orderBy('name')->get();

        return SpaPage::render('Devices/Create', compact('cabinets', 'models'));
    }

    public function store(Request $request)
    {
        $request->merge([
            'inv' => is_string($request->input('inv')) ? trim((string) $request->input('inv')) : $request->input('inv'),
            'ip' => is_string($request->input('ip')) ? trim((string) $request->input('ip')) : $request->input('ip'),
            'mac_address' => is_string($request->input('mac_address')) ? trim((string) $request->input('mac_address')) : $request->input('mac_address'),
        ]);

        $data = $request->validate([
            'inv' => 'required|string|max:20',
            'ip' => 'nullable|ipv4|max:15',
            'serial_number' => 'required|string|max:20',
            'login' => 'nullable|string|max:20',
            'password' => 'nullable|string|max:50',
            'mac_address' => ['nullable', 'string', 'max:48', 'regex:/^([0-9A-Fa-f]{2}([:\-])){5}[0-9A-Fa-f]{2}$/'],
            'status_transfer' => 'required|in:keeping,at_work,written_off,disposed_of',
            'status_work' => 'required|in:in_repair,on_work',
            'id_cabinet' => 'nullable|exists:cabinets,id',
            'id_model' => 'nullable|exists:hardware_models,id',
        ], [
            'ip.ipv4' => 'Введите корректный IPv4-адрес.',
            'mac_address.regex' => 'Введите MAC-адрес в формате AA:BB:CC:DD:EE:FF или AA-BB-CC-DD-EE-FF.',
        ]);

        // Нормализуем IP: пустая строка считаем "не задано".
        if (array_key_exists('ip', $data) && is_string($data['ip'])) {
            $data['ip'] = trim($data['ip']);
            if ($data['ip'] === '') {
                $data['ip'] = null;
            }
        }
        if (array_key_exists('mac_address', $data) && is_string($data['mac_address'])) {
            $data['mac_address'] = trim($data['mac_address']);
            if ($data['mac_address'] === '') {
                $data['mac_address'] = null;
            } else {
                $data['mac_address'] = strtoupper(str_replace('-', ':', $data['mac_address']));
            }
        }

        $this->assertUniqueDeviceFields($data);

        $device = Device::create($data);
        activity()->causedBy(auth()->user())->performedOn($device)->log('Устройство добавлено');

        return redirect()->route('devices.index')
            ->with('success', 'Устройство добавлено.')
            ->setStatusCode(303);
    }

    public function edit(Request $request, Device $device)
    {
        $cabinets = Cabinet::orderBy('name')->get();
        $models = \App\Models\HardwareModel::with('maker', 'type')
            ->whereHas('type', fn ($q) => $q->where('category', Type::CATEGORY_DEVICE))
            ->orderBy('name')->get();

        $historyQuery = Activity::query()
            ->with('causer')
            ->where('subject_type', Device::class)
            ->where('subject_id', $device->id)
            ->where('description', 'Устройство изменено')
            ->orderByDesc('created_at');
        if ($request->filled('history_date_from')) {
            $historyQuery->whereDate('created_at', '>=', $request->string('history_date_from')->toString());
        }
        if ($request->filled('history_date_to')) {
            $historyQuery->whereDate('created_at', '<=', $request->string('history_date_to')->toString());
        }
        $historyPerPage = PaginationPerPage::resolve($request, 10, 'history_per_page');
        $history = $historyQuery
            ->paginate($historyPerPage, ['*'], 'history_page')
            ->withQueryString()
            ->through(function (Activity $a) {
                $changes = [];
                $storedChanges = $a->properties?->get('changes');
                if (is_array($storedChanges)) {
                    foreach ($storedChanges as $change) {
                        if (! is_array($change)) {
                            continue;
                        }
                        $changes[] = [
                            'field' => (string) ($change['field'] ?? ''),
                            'old' => (string) ($change['old'] ?? '—'),
                            'new' => (string) ($change['new'] ?? '—'),
                        ];
                    }
                }

                return [
                    'id' => $a->id,
                    'created_at' => $a->created_at?->format('d.m.Y'),
                    'description' => $a->description,
                    'causer' => $a->causer?->full_name ?? $a->causer?->login ?? '—',
                    'changes' => $changes,
                ];
            });

        return SpaPage::render('Devices/Edit', [
            'device' => $device,
            'cabinets' => $cabinets,
            'models' => $models,
            'history' => $history,
            'historyFilters' => FilterProps::strings($request, ['history_date_from', 'history_date_to']),
        ]);
    }

    public function update(Request $request, Device $device)
    {
        $request->merge([
            'inv' => is_string($request->input('inv')) ? trim((string) $request->input('inv')) : $request->input('inv'),
            'ip' => is_string($request->input('ip')) ? trim((string) $request->input('ip')) : $request->input('ip'),
            'mac_address' => is_string($request->input('mac_address')) ? trim((string) $request->input('mac_address')) : $request->input('mac_address'),
        ]);

        $data = $request->validate([
            'inv' => 'required|string|max:20',
            'ip' => 'nullable|ipv4|max:15',
            'serial_number' => 'required|string|max:20',
            'login' => 'nullable|string|max:20',
            'password' => 'nullable|string|max:50',
            'mac_address' => ['nullable', 'string', 'max:48', 'regex:/^([0-9A-Fa-f]{2}([:\-])){5}[0-9A-Fa-f]{2}$/'],
            'status_transfer' => 'required|in:keeping,at_work,written_off,disposed_of',
            'status_work' => 'required|in:in_repair,on_work',
            'id_cabinet' => 'nullable|exists:cabinets,id',
            'id_model' => 'nullable|exists:hardware_models,id',
        ], [
            'ip.ipv4' => 'Введите корректный IPv4-адрес.',
            'mac_address.regex' => 'Введите MAC-адрес в формате AA:BB:CC:DD:EE:FF или AA-BB-CC-DD-EE-FF.',
        ]);

        if (array_key_exists('ip', $data) && is_string($data['ip'])) {
            $data['ip'] = trim($data['ip']);
            if ($data['ip'] === '') {
                $data['ip'] = null;
            }
        }
        if (array_key_exists('mac_address', $data) && is_string($data['mac_address'])) {
            $data['mac_address'] = trim($data['mac_address']);
            if ($data['mac_address'] === '') {
                $data['mac_address'] = null;
            } else {
                $data['mac_address'] = strtoupper(str_replace('-', ':', $data['mac_address']));
            }
        }

        $this->assertUniqueDeviceFields($data, $device->id);

        $device->load(['cabinet', 'hardwareModel.maker', 'hardwareModel.type']);
        $before = [
            'inv' => $device->inv,
            'serial_number' => $device->serial_number,
            'ip' => $device->ip,
            'login' => $device->login,
            'password' => $device->password,
            'mac_address' => $device->mac_address,
            'status_transfer' => $device->statusTransferLabel(),
            'status_work' => $device->statusWorkLabel(),
            'cabinet' => $device->cabinet?->name,
            'model' => $device->hardwareModel?->name,
        ];

        $device->update($data);
        $device->load(['cabinet', 'hardwareModel.maker', 'hardwareModel.type']);
        $after = [
            'inv' => $device->inv,
            'serial_number' => $device->serial_number,
            'ip' => $device->ip,
            'login' => $device->login,
            'password' => $device->password,
            'mac_address' => $device->mac_address,
            'status_transfer' => $device->statusTransferLabel(),
            'status_work' => $device->statusWorkLabel(),
            'cabinet' => $device->cabinet?->name,
            'model' => $device->hardwareModel?->name,
        ];

        $labels = [
            'inv' => 'Инв. номер',
            'serial_number' => 'Серийный номер',
            'ip' => 'IP',
            'login' => 'Логин',
            'password' => 'Пароль',
            'mac_address' => 'MAC',
            'status_transfer' => 'Статус перемещения',
            'status_work' => 'Статус работы',
            'cabinet' => 'Кабинет',
            'model' => 'Модель',
        ];

        $changes = [];
        foreach ($labels as $key => $label) {
            $oldValue = (string) ($before[$key] ?? '');
            $newValue = (string) ($after[$key] ?? '');
            if ($oldValue === $newValue) {
                continue;
            }
            $changes[] = [
                'field' => $label,
                'old' => $oldValue !== '' ? $oldValue : '—',
                'new' => $newValue !== '' ? $newValue : '—',
            ];
        }

        if ($changes !== []) {
            activity()
                ->causedBy(auth()->user())
                ->performedOn($device)
                ->withProperties(['changes' => $changes])
                ->log('Устройство изменено');
        }

        return redirect()->route('devices.index')
            ->with('success', 'Устройство обновлено.')
            ->setStatusCode(303);
    }

    /**
     * Уникальность inv / serial / IP среди активных (не в архиве) устройств.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertUniqueDeviceFields(array $data, ?int $ignoreDeviceId = null): void
    {
        $query = Device::query()->notArchived();
        if ($ignoreDeviceId !== null) {
            $query->where('id', '!=', $ignoreDeviceId);
        }

        $dupErrors = [];
        if ($query->clone()->where('inv', $data['inv'])->exists()) {
            $dupErrors['inv'] = 'Устройство с таким инв. номером уже есть в учёте (не в архиве).';
        }
        if ($query->clone()->where('serial_number', $data['serial_number'])->exists()) {
            $dupErrors['serial_number'] = 'Устройство с таким серийным номером уже есть в учёте (не в архиве).';
        }
        if (! empty($data['ip']) && $query->clone()->where('ip', $data['ip'])->exists()) {
            $dupErrors['ip'] = 'Устройство с таким IP-адресом уже есть в учёте (не в архиве).';
        }

        if ($dupErrors !== []) {
            throw ValidationException::withMessages($dupErrors);
        }
    }

    public function archiveBulk(Request $request)
    {
        $data = $request->validate([
            'device_ids' => 'required|array|min:1',
            'device_ids.*' => 'integer|exists:devices,id',
        ]);

        $ids = array_values(array_unique($data['device_ids']));

        $devices = Device::query()
            ->whereIn('id', $ids)
            ->whereNull('archived_at')
            ->get();

        foreach ($devices as $device) {
            $device->update(['archived_at' => now()]);
            try {
                activity()->causedBy(auth()->user())->performedOn($device)->log('Устройство перенесено в архив');
            } catch (\Throwable $e) {
            }
        }

        $count = $devices->count();

        return redirect()->route('devices.index')
            ->with(
                'success',
                $count > 0
                    ? "В архив перенесено устройств: {$count}."
                    : 'Ни одно из выбранных устройств не удалось архивировать.'
            )
            ->setStatusCode(303);
    }

    public function archive(Device $device)
    {
        $device->update(['archived_at' => now()]);
        try {
            activity()->causedBy(auth()->user())->performedOn($device)->log('Устройство перенесено в архив');
        } catch (\Throwable $e) {
        }

        return redirect()->route('devices.index')
            ->with('success', 'Устройство перенесено в архив.')
            ->setStatusCode(303);
    }

    public function restorePreview(Request $request, DeviceRestoreService $restoreService): JsonResponse
    {
        $data = $request->validate([
            'device_ids' => 'required|array|min:1',
            'device_ids.*' => 'integer|exists:devices,id',
        ]);

        $ids = array_values(array_unique($data['device_ids']));
        $devices = $restoreService->archivedDevices($ids);

        return response()->json($restoreService->preview($devices));
    }

    public function restoreBulk(Request $request, DeviceRestoreService $restoreService)
    {
        $data = $request->validate([
            'device_ids' => 'required|array|min:1',
            'device_ids.*' => 'integer|exists:devices,id',
            'overrides' => 'nullable|array',
            'overrides.*' => 'array',
            'overrides.*.inv' => 'nullable|string|max:20',
            'overrides.*.serial_number' => 'nullable|string|max:20',
            'overrides.*.ip' => 'nullable|string|max:15',
        ]);

        $ids = array_values(array_unique($data['device_ids']));
        $devices = $restoreService->archivedDevices($ids);
        $overrides = is_array($data['overrides'] ?? null) ? $data['overrides'] : [];

        if ($devices->isNotEmpty() && $overrides === []) {
            $preview = $restoreService->preview($devices);
            if ($preview['has_conflicts']) {
                throw ValidationException::withMessages([
                    'restore' => 'Невозможно восстановить: совпадают поля с активными устройствами. Укажите новые значения.',
                ]);
            }
        }

        $count = $restoreService->restore($devices, $overrides);

        return redirect()->route('archived.index', ['tab' => 'devices'])
            ->with(
                'success',
                $count > 0
                    ? "Восстановлено устройств: {$count}."
                    : 'Ни одно из выбранных устройств не удалось восстановить.'
            )
            ->setStatusCode(303);
    }

    public function deleteBulkFromArchive(Request $request)
    {
        $data = $request->validate([
            'device_ids' => 'required|array|min:1',
            'device_ids.*' => 'integer|exists:devices,id',
        ]);

        $ids = array_values(array_unique($data['device_ids']));

        $devices = Device::query()
            ->whereIn('id', $ids)
            ->whereNotNull('archived_at')
            ->get();

        $deleted = 0;
        foreach ($devices as $device) {
            activity()->causedBy(auth()->user())->performedOn($device)->log('Устройство удалено из архива');
            $device->delete();
            $deleted++;
        }

        $count = $deleted;

        return redirect()->route('archived.index', ['tab' => 'devices'])
            ->with(
                'success',
                $count > 0
                    ? "Удалено устройств из архива: {$count}."
                    : 'Ни одну из выбранных позиций не удалось удалить из архива.'
            )
            ->setStatusCode(303);
    }

    public function restore(Request $request, Device $device, DeviceRestoreService $restoreService)
    {
        if ($device->archived_at === null) {
            return redirect()->route('archived.index', ['tab' => 'devices'])
                ->with('error', 'Устройство не находится в архиве.')
                ->setStatusCode(303);
        }

        $data = $request->validate([
            'overrides' => 'nullable|array',
            'overrides.inv' => 'nullable|string|max:20',
            'overrides.serial_number' => 'nullable|string|max:20',
            'overrides.ip' => 'nullable|string|max:15',
        ]);

        $overrides = is_array($data['overrides'] ?? null) ? $data['overrides'] : [];
        $overridesByDeviceId = $overrides !== [] ? [$device->id => $overrides] : [];

        if ($overrides === []) {
            $preview = $restoreService->preview(collect([$device]));
            if ($preview['has_conflicts']) {
                throw ValidationException::withMessages([
                    'restore' => 'Невозможно восстановить: совпадают поля с активными устройствами. Укажите новые значения.',
                ]);
            }
        }

        $restoreService->restore(collect([$device]), $overridesByDeviceId);

        return redirect()->route('archived.index', ['tab' => 'devices'])
            ->with('success', 'Устройство восстановлено.')
            ->setStatusCode(303);
    }

    public function destroy(Device $device)
    {
        $wasArchived = $device->archived_at !== null;

        activity()->causedBy(auth()->user())->performedOn($device)->log(
            $wasArchived ? 'Устройство удалено из архива' : 'Устройство удалено'
        );
        $device->delete();

        if ($wasArchived) {
            return redirect()
                ->route('archived.index', ['tab' => 'devices'])
                ->with('success', 'Устройство удалено из архива.')
                ->setStatusCode(303);
        }

        return redirect()->route('devices.index')
            ->with('success', 'Устройство удалено.')
            ->setStatusCode(303);
    }
}
