<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Cabinet;
use App\Models\Device;
use App\Models\Supply;
use App\Models\TransferOperation;
use App\Models\User;
use App\Services\ExternalMonitoring\ExternalRequestDetailsFetcher;
use App\Services\ExternalMonitoring\ExternalRequestStatusNotifier;
use App\Support\ExternalRequestPersonLabel;
use App\Support\FilterProps;
use App\Support\PaginationPerPage;
use App\Support\SpaPage;
use App\Support\SupplyBucketBalances;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

/** Заявки: список, детали, смена статуса, связь с внешним мониторингом и уведомлениями. */
class ApplicationController extends Controller
{
    public function index(Request $request, ExternalRequestDetailsFetcher $detailsFetcher)
    {
        Log::info('applications.index request', [
            'method' => $request->method(),
            'path' => $request->path(),
            'query' => $request->query(),
            'referer' => $request->headers->get('referer'),
            'x_inertia' => $request->headers->get('x-inertia'),
            'user_agent' => $request->userAgent(),
            'user_id' => optional($request->user())->id,
        ]);

        $query = Application::query()->with(['user', 'device.cabinet']);

        if ($request->filled('filter_status')) {
            $query->where('status', $request->filter_status);
        }
        if ($request->filled('filter_date_from')) {
            $this->applyDisplayDateFromFilter($query, $request->string('filter_date_from')->toString());
        }
        if ($request->filled('filter_date_to')) {
            $this->applyDisplayDateToFilter($query, $request->string('filter_date_to')->toString());
        }
        if ($request->filled('filter_executor_id')) {
            $query->where('id_users', (int) $request->input('filter_executor_id'));
        }

        $externalDetailsByRequestId = $this->loadExternalDetailsByRequestId($detailsFetcher);

        if ($request->filled('filter_initiator')) {
            $this->applyInitiatorFilter(
                $query,
                $request->string('filter_initiator')->toString(),
                $externalDetailsByRequestId,
            );
        }
        if ($request->filled('filter_cabinet_id')) {
            $this->applyCabinetFilter(
                $query,
                (int) $request->input('filter_cabinet_id'),
                $externalDetailsByRequestId,
            );
        }
        $perPage = PaginationPerPage::resolve($request, 10);
        $applications = $query
            ->orderByDesc(DB::raw('DATE(COALESCE(display_date, created_at))'))
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $applications = $applications->through(function (Application $a) use ($externalDetailsByRequestId) {
            $fallbackName = 'Внешняя заявка #'.($a->external_id ?: $a->id);
            $name = $fallbackName;
            $cabinet = $a->device?->cabinet?->name ?? '—';

            if ($a->external_source === 'external_requests' && is_numeric($a->external_id)) {
                $externalDetails = $externalDetailsByRequestId[(int) $a->external_id] ?? null;
                if (is_array($externalDetails)) {
                    try {
                        $name = $this->buildExternalNameFromDetails($externalDetails, (int) $a->external_id) ?: $fallbackName;
                        $cabinetNames = $this->extractCabinetNamesFromExternalDetails($externalDetails);
                        if ($cabinetNames !== []) {
                            $cabinet = implode(', ', $cabinetNames);
                        }
                    } catch (\Throwable) {
                        $name = $fallbackName;
                    }
                }
            }

            $externalDetails = ($a->external_source === 'external_requests' && is_numeric($a->external_id))
                ? ($externalDetailsByRequestId[(int) $a->external_id] ?? null)
                : null;

            return [
                'id' => $a->id,
                'date' => $this->resolveApplicationDisplayDate($a, $externalDetails),
                'name' => $name,
                'initiator' => $this->resolveInitiatorLabel($a, $externalDetails),
                'executor' => in_array((string) $a->status, [...Application::ACTIVE_WORK_STATUSES, 'completed'], true)
                    ? ($a->user?->full_name ?? '—')
                    : '—',
                'cabinet' => $cabinet,
                'status' => $a->status,
                'status_label' => $a->statusLabel(),
            ];
        });

        $executorOptions = User::query()
            ->whereIn('id', function ($sub) {
                $sub->from('applications')
                    ->select('id_users')
                    ->whereNotNull('id_users')
                    ->distinct();
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'login'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'label' => trim($u->full_name) !== '' ? "{$u->full_name} ({$u->login})" : $u->login,
            ])
            ->values();

        $initiatorOptions = $this->buildInitiatorOptions($externalDetailsByRequestId);

        $cabinetOptions = Cabinet::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Cabinet $cabinet) => [
                'id' => $cabinet->id,
                'label' => $cabinet->name,
            ])
            ->values();

        return SpaPage::render('Applications/Index', [
            'applications' => $applications,
            'executorOptions' => $executorOptions,
            'initiatorOptions' => $initiatorOptions,
            'cabinetOptions' => $cabinetOptions,
            'integration' => [
                'inbound_requests_endpoint' => url('/api/integrations/external-requests'),
                'inbound_status_endpoint' => url('/api/integrations/external-requests/status'),
                'outbound_status_endpoint' => config('monitoring_requests.outgoing_status_url') ?: null,
            ],
            'filters' => FilterProps::strings($request, [
                'filter_status',
                'filter_executor_id',
                'filter_initiator',
                'filter_cabinet_id',
                'filter_date_from',
                'filter_date_to',
            ]),
        ]);
    }

    public function create(Request $request)
    {
        $cabinets = Cabinet::query()->orderBy('name')->get(['id', 'name']);

        $devices = Device::query()
            ->with(['cabinet', 'hardwareModel.maker'])
            ->notArchived()
            ->orderedByCabinet()
            ->get()
            ->map(fn (Device $d) => [
                'id' => $d->id,
                'inv' => $d->inv,
                'ip' => $d->ip,
                'id_cabinet' => $d->id_cabinet,
                'label' => trim(
                    ($d->cabinet?->name ? "Каб. {$d->cabinet->name} — " : '')
                    ."инв. {$d->inv}, "
                    .($d->hardwareModel?->maker?->name ? $d->hardwareModel->maker->name.' ' : '')
                    .($d->hardwareModel?->name ?? '—')
                    .($d->ip ? " ({$d->ip})" : '')
                ),
            ])
            ->values();

        $users = User::query()
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'login'])
            ->map(fn (User $u) => [
                'id' => $u->id,
                'full_name' => trim($u->full_name) !== '' ? "{$u->full_name} ({$u->login})" : $u->login,
            ])
            ->values();

        return SpaPage::render('Applications/Create', [
            'cabinets' => $cabinets,
            'devices' => $devices,
            'users' => $users,
            'workTypes' => [
                \App\Support\ExternalRequestWorkType::LABEL_PRINT,
                \App\Support\ExternalRequestWorkType::LABEL_PRINTER_SERVICE,
            ],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'work_type' => ['required', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:2000'],
            'id_cabinet' => ['nullable', 'integer', 'exists:cabinets,id'],
            'id_devices' => ['nullable', 'integer', 'exists:devices,id'],
            'id_users' => ['nullable', 'integer', 'exists:users,id'],
            'date' => ['required', 'date'],
        ], [
            'work_type.required' => 'Выберите или укажите тип работ.',
            'description.required' => 'Заполните описание заявки.',
            'date.required' => 'Укажите дату заявки.',
        ]);

        $currentUser = $request->user();
        $device = ! empty($data['id_devices']) ? Device::with('cabinet')->find((int) $data['id_devices']) : null;
        $cabinet = ! empty($data['id_cabinet'])
            ? Cabinet::find((int) $data['id_cabinet'])
            : $device?->cabinet;

        $snapshot = [
            'creator' => [
                'fio' => $currentUser->full_name,
                'login' => $currentUser->login,
            ],
            'request_layout_title' => trim($data['work_type']),
            'request_layout' => [
                'title' => trim($data['work_type']),
                'cabinet' => $cabinet ? [['id' => $cabinet->id, 'name' => $cabinet->name]] : [],
            ],
            'data' => [
                'Описание' => trim($data['description']),
            ],
        ];

        $application = Application::create([
            'status' => ! empty($data['id_users']) ? 'at_work' : 'new',
            'id_devices' => $data['id_devices'] ?: null,
            'id_users' => $data['id_users'] ?: null,
            'display_date' => $data['date'],
            'external_source' => null,
            'external_id' => null,
            'external_initiator_name' => trim("{$currentUser->full_name} ({$currentUser->login})"),
            'external_inbound_snapshot' => $snapshot,
        ]);

        return redirect()
            ->route('applications.show', $application->id)
            ->with('success', 'Заявка создана.')
            ->setStatusCode(303);
    }

    /**
     * @return array<int, array<string, mixed>|null>
     */
    private function loadExternalDetailsByRequestId(ExternalRequestDetailsFetcher $detailsFetcher): array
    {
        $externalIds = Application::query()
            ->where('external_source', 'external_requests')
            ->whereNotNull('external_id')
            ->distinct()
            ->pluck('external_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->values()
            ->all();

        if ($externalIds === []) {
            return [];
        }

        return $detailsFetcher->fetchManyByIds($externalIds);
    }

    /**
     * @param  array<int, array<string, mixed>|null>  $externalDetailsByRequestId
     * @return list<array{value: string, label: string}>
     */
    private function buildInitiatorOptions(array $externalDetailsByRequestId): array
    {
        $applications = Application::query()
            ->select(['id', 'external_source', 'external_id', 'external_initiator_name'])
            ->orderBy('id')
            ->get();

        $labels = [];
        foreach ($applications as $application) {
            $externalDetails = $this->externalDetailsForApplication($application, $externalDetailsByRequestId);
            $label = $this->resolveInitiatorLabel($application, $externalDetails);
            if ($label !== '—') {
                $labels[$label] = $label;
            }
        }

        $options = array_keys($labels);
        sort($options, SORT_FLAG_CASE | SORT_NATURAL);

        return array_map(
            fn (string $label) => ['value' => $label, 'label' => $label],
            $options,
        );
    }

    /**
     * @param  array<int, array<string, mixed>|null>  $externalDetailsByRequestId
     * @param  \Illuminate\Database\Eloquent\Builder<Application>  $query
     */
    private function applyInitiatorFilter($query, string $label, array $externalDetailsByRequestId): void
    {
        $matchingIds = $this->resolveApplicationIdsByInitiatorLabel($label, $externalDetailsByRequestId);
        $query->whereIn('applications.id', $matchingIds !== [] ? $matchingIds : [-1]);
    }

    /**
     * @param  array<int, array<string, mixed>|null>  $externalDetailsByRequestId
     * @return list<int>
     */
    private function resolveApplicationIdsByInitiatorLabel(string $label, array $externalDetailsByRequestId): array
    {
        $needle = trim($label);
        if ($needle === '') {
            return [];
        }

        $applications = Application::query()
            ->select(['id', 'external_source', 'external_id', 'external_initiator_name'])
            ->orderBy('id')
            ->get();

        $ids = [];
        foreach ($applications as $application) {
            $externalDetails = $this->externalDetailsForApplication($application, $externalDetailsByRequestId);
            if ($this->resolveInitiatorLabel($application, $externalDetails) === $needle) {
                $ids[] = (int) $application->id;
            }
        }

        return $ids;
    }

    /**
     * @param  array<int, array<string, mixed>|null>  $externalDetailsByRequestId
     * @param  \Illuminate\Database\Eloquent\Builder<Application>  $query
     */
    private function applyCabinetFilter($query, int $cabinetId, array $externalDetailsByRequestId): void
    {
        $cabinetName = Cabinet::query()->whereKey($cabinetId)->value('name');
        $cabinetName = is_string($cabinetName) ? trim($cabinetName) : '';
        if ($cabinetName === '') {
            $query->whereRaw('1 = 0');

            return;
        }

        $matchingIds = $this->resolveApplicationIdsByCabinet($cabinetId, $cabinetName, $externalDetailsByRequestId);
        $query->whereIn('applications.id', $matchingIds !== [] ? $matchingIds : [-1]);
    }

    /**
     * @param  array<int, array<string, mixed>|null>  $externalDetailsByRequestId
     * @return list<int>
     */
    private function resolveApplicationIdsByCabinet(int $cabinetId, string $cabinetName, array $externalDetailsByRequestId): array
    {
        $applications = Application::query()
            ->with(['device.cabinet'])
            ->orderBy('id')
            ->get();

        $ids = [];
        foreach ($applications as $application) {
            if ($this->applicationMatchesCabinet($application, $cabinetId, $cabinetName, $externalDetailsByRequestId)) {
                $ids[] = (int) $application->id;
            }
        }

        return $ids;
    }

    /**
     * @param  array<int, array<string, mixed>|null>  $externalDetailsByRequestId
     */
    private function applicationMatchesCabinet(
        Application $application,
        int $cabinetId,
        string $cabinetName,
        array $externalDetailsByRequestId,
    ): bool {
        if ((int) ($application->device?->id_cabinet ?? 0) === $cabinetId) {
            return true;
        }

        $externalDetails = $this->externalDetailsForApplication($application, $externalDetailsByRequestId);
        $cabinetNames = is_array($externalDetails)
            ? $this->extractCabinetNamesFromExternalDetails($externalDetails)
            : [];

        if ($cabinetNames === []) {
            $snapshot = $application->external_inbound_snapshot;
            if (is_array($snapshot)) {
                $cabinetNames = $this->extractCabinetNamesFromExternalDetails($snapshot);
            }
        }

        return $this->cabinetNamesInclude($cabinetNames, $cabinetName);
    }

    /**
     * @param  array<string>  $cabinetNames
     */
    private function cabinetNamesInclude(array $cabinetNames, string $cabinetName): bool
    {
        $needle = mb_strtolower(trim($cabinetName), 'UTF-8');
        if ($needle === '') {
            return false;
        }

        foreach ($cabinetNames as $name) {
            if (mb_strtolower(trim((string) $name), 'UTF-8') === $needle) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<int, array<string, mixed>|null>  $externalDetailsByRequestId
     * @return array<string, mixed>|null
     */
    private function externalDetailsForApplication(Application $application, array $externalDetailsByRequestId): ?array
    {
        if ($application->external_source !== 'external_requests' || ! is_numeric($application->external_id)) {
            return null;
        }

        $details = $externalDetailsByRequestId[(int) $application->external_id] ?? null;

        return is_array($details) ? $details : null;
    }

    public function show(Request $request, Application $application, ExternalRequestDetailsFetcher $detailsFetcher)
    {
        Log::info('applications.show request', [
            'method' => $request->method(),
            'path' => $request->path(),
            'query' => $request->query(),
            'referer' => $request->headers->get('referer'),
            'x_inertia' => $request->headers->get('x-inertia'),
            'user_agent' => $request->userAgent(),
            'user_id' => optional($request->user())->id,
            'application_id' => $application->id,
        ]);

        $this->authorizeView($application);
        $application->load(['device.cabinet', 'device.hardwareModel', 'user']);
        [$externalDetails, $externalError] = $this->resolveExternalDetailsForShow(
            $application,
            $detailsFetcher,
            (string) $request->query('skip_external_fetch', '') === '1'
        );

        $cabinetIds = $this->resolveCabinetIdsForApplication($application, $externalDetails);
        $cabinetDevicesById = [];
        $cabinetDevicesByName = [];
        $devices = collect();
        if ($cabinetIds !== []) {
            $devices = Device::query()
                ->with(['cabinet', 'hardwareModel.maker', 'hardwareModel.type'])
                ->notArchived()
                ->whereIn('id_cabinet', $cabinetIds)
                ->get();

            foreach ($devices as $d) {
                $cabinetId = (string) $d->id_cabinet;
                $cabinetDevicesById[$cabinetId] ??= [];
                $cabinetDevicesById[$cabinetId][] = [
                    'id' => $d->id,
                    'inv' => $d->inv,
                    'ip' => $d->ip,
                    'serial_number' => $d->serial_number,
                    'model' => $d->hardwareModel?->name ?? null,
                    'maker' => $d->hardwareModel?->maker?->name ?? null,
                    'type' => $d->hardwareModel?->type?->name ?? null,
                ];

                $cabinetName = trim((string) ($d->cabinet?->name ?? ''));
                if ($cabinetName !== '') {
                    $cabinetDevicesByName[$cabinetName] ??= [];
                    $cabinetDevicesByName[$cabinetName][] = [
                        'id' => $d->id,
                        'inv' => $d->inv,
                        'ip' => $d->ip,
                        'serial_number' => $d->serial_number,
                        'model' => $d->hardwareModel?->name ?? null,
                        'maker' => $d->hardwareModel?->maker?->name ?? null,
                        'type' => $d->hardwareModel?->type?->name ?? null,
                    ];
                }
            }
        }

        $linkableDevices = $devices->map(function (Device $d) {
            return [
                'id' => $d->id,
                'inv' => $d->inv,
                'ip' => $d->ip,
                'serial_number' => $d->serial_number,
                'model' => $d->hardwareModel?->name ?? null,
                'maker' => $d->hardwareModel?->maker?->name ?? null,
                'type' => $d->hardwareModel?->type?->name ?? null,
                'cabinet_name' => $d->cabinet?->name ?? null,
            ];
        })->values()->all();

        $fallbackName = 'Внешняя заявка #'.($application->external_id ?: $application->id);

        $computedName = $fallbackName;
        if (is_array($externalDetails) && $application->external_source === 'external_requests' && is_numeric($application->external_id)) {
            try {
                $computedName = $this->buildExternalNameFromDetails($externalDetails, (int) $application->external_id) ?: $fallbackName;
            } catch (\Throwable $e) {
                $computedName = $fallbackName;
            }
        }

        $applicationPayload = [
            'id' => $application->id,
            'name' => $computedName,
            'date' => $this->resolveApplicationDisplayDate($application, is_array($externalDetails) ? $externalDetails : null),
            'status' => $application->status,
            'status_label' => $application->statusLabel(),
            'id_users' => $application->id_users,
            'external_source' => $application->external_source,
            'external_id' => $application->external_id,
            'user_name' => $application->user?->full_name,
            'external_details' => $externalDetails,
            'external_error' => $externalError,
            'cabinet_devices_by_id' => $cabinetDevicesById,
            'cabinet_devices_by_name' => $cabinetDevicesByName,
            'id_devices' => $application->id_devices,
            'linked_device' => $this->formatLinkedDevicePayload($application->device),
            'linkable_devices' => $linkableDevices,
            'completion_comment' => $application->completion_comment,
            'return_to_work_reason' => $application->return_to_work_reason,
        ];

        return SpaPage::render('Applications/Show', [
            'application' => $applicationPayload,
            'attached_supplies' => $this->resolveAttachedSuppliesForApplication($application),
            'supplies' => $this->resolveSuppliesForApplicationByCabinet($cabinetIds),
            'compatible_supplies' => [],
            'integration' => [
                'inbound_requests_endpoint' => url('/api/integrations/external-requests'),
                'inbound_status_endpoint' => url('/api/integrations/external-requests/status'),
                'outbound_status_endpoint' => config('monitoring_requests.outgoing_status_url') ?: null,
            ],
        ]);
    }

    public function update(
        Request $request,
        Application $application,
        ExternalRequestStatusNotifier $notifier,
        ExternalRequestDetailsFetcher $detailsFetcher
    ) {
        $this->authorizeView($application);
        $performedByLogin = (string) (auth()->user()->login ?? '');

        if ($request->has('unlink_device') && auth()->user()->isSenior()) {
            if (! in_array((string) $application->status, ['new', ...Application::ACTIVE_WORK_STATUSES], true)) {
                return redirect()->back()->with('error', 'Снять привязку устройства можно только для заявок «Новая», «В работе» или «Возвращена в работу».');
            }
            $application->update(['id_devices' => null]);

            return redirect()->route('applications.show', [
                'application' => $application->id,
                'skip_external_fetch' => 1,
            ])->with('success', 'Привязка устройства снята.');
        }

        if ($request->has('link_device') && auth()->user()->isSenior()) {
            if (! in_array((string) $application->status, ['new', ...Application::ACTIVE_WORK_STATUSES], true)) {
                return redirect()->back()->with('error', 'Привязать устройство можно только для заявок «Новая», «В работе» или «Возвращена в работу».');
            }

            $data = $request->validate([
                'id_devices' => [
                    'required',
                    'integer',
                    Rule::exists('devices', 'id')->where(fn ($q) => $q->whereNull('archived_at')),
                ],
            ]);

            $externalDetailsForLink = null;
            if ($application->external_source === 'external_requests' && is_numeric($application->external_id)) {
                try {
                    $externalDetailsForLink = $detailsFetcher->fetchById((int) $application->external_id);
                } catch (\Throwable) {
                    $externalDetailsForLink = null;
                }
            }

            $cabinetIds = $this->resolveCabinetIdsForApplication($application, $externalDetailsForLink);
            if ($cabinetIds === []) {
                return redirect()->back()->with(
                    'error',
                    'Не удалось определить кабинет заявки: проверьте данные во внешней системе или обновите страницу и повторите попытку.'
                );
            }

            $deviceCabinetId = Device::query()
                ->notArchived()
                ->whereKey((int) $data['id_devices'])
                ->value('id_cabinet');

            if (! is_numeric($deviceCabinetId) || ! in_array((int) $deviceCabinetId, $cabinetIds, true)) {
                return redirect()->back()->with('error', 'Это устройство не относится к кабинетам заявки.');
            }

            $application->update(['id_devices' => (int) $data['id_devices']]);

            return redirect()->route('applications.show', [
                'application' => $application->id,
                'skip_external_fetch' => 1,
            ])->with('success', 'Устройство привязано к заявке.');
        }

        if ($request->has('start_work')) {
            if ((string) $application->status !== 'new') {
                return redirect()->back()->with('error', 'Взять в работу можно только заявку в статусе «Новая».');
            }

            if ($this->shouldNotifyExternalStatus($application)) {
                try {
                    $notifier->sendInProgress($application, $performedByLogin);
                } catch (\Throwable $e) {
                    return redirect()->back()->with('error', 'Не удалось отправить статус во внешнюю систему: '.$e->getMessage());
                }
            }

            $application->update([
                'status' => 'at_work',
                'id_users' => auth()->id(),
            ]);

            return redirect()->route('applications.show', [
                'application' => $application->id,
            ])->with('success', 'Заявка переведена в работу.');
        }

        if ($request->has('complete')) {
            $data = $request->validate([
                'completion_comment' => ['nullable', 'string', 'max:2000'],
            ]);
            $commentText = trim((string) ($data['completion_comment'] ?? ''));
            $commentForExternal = $commentText !== '' ? $commentText : null;

            $shouldNotifyCompleted =
                $this->shouldNotifyExternalStatus($application)
                || ($application->return_to_work_reason !== null && is_numeric($application->external_id));

            if ($shouldNotifyCompleted) {
                try {
                    $notifier->sendCompleted($application, $commentForExternal, $performedByLogin);
                } catch (\Throwable $e) {
                    return redirect()->back()->with('error', 'Не удалось отправить статус во внешнюю систему: '.$e->getMessage());
                }
            }
            $application->update([
                'status' => 'completed',
                'completion_comment' => $commentForExternal,
                'return_to_work_reason' => null,
            ]);

            return redirect()->route('applications.index')->with('success', 'Заявка закрыта.');
        }

        if ($request->has('unlink_supply')) {
            if (! in_array((string) $application->status, Application::ACTIVE_WORK_STATUSES, true)) {
                return redirect()->back()->with(
                    'error',
                    'Отвязать расходный материал можно только для заявок «В работе» или «Возвращена в работу».'
                );
            }

            $data = $request->validate([
                'id_supply' => ['required', 'integer', 'exists:supplies,id'],
                'quantity' => ['nullable', 'integer', 'min:1'],
            ]);

            try {
                $this->unlinkSupplyFromApplication(
                    $application,
                    (int) $data['id_supply'],
                    isset($data['quantity']) ? (int) $data['quantity'] : null
                );
            } catch (\RuntimeException $e) {
                return redirect()->back()->with('error', $e->getMessage());
            }

            return redirect()->route('applications.show', [
                'application' => $application->id,
                'skip_external_fetch' => 1,
            ])->with('success', 'Расходный материал отвязан от заявки, остаток возвращён на склад.');
        }

        if ($request->has('commit_supplies')) {
            // Для расходников используем только локальные данные (без обращений во внешнюю систему).
            $cabinetIds = $this->resolveCabinetIdsForSupplyByApplication($application);
            $allowedSupplyIds = $this->resolveAllowedSupplyIdsForCabinets($cabinetIds);
            $payload = $request->validate([
                'items' => ['required', 'array', 'min:1'],
                'items.*.id_supply' => [
                    'required',
                    'integer',
                    'exists:supplies,id',
                    Rule::in($allowedSupplyIds),
                ],
                'items.*.quantity' => ['required', 'integer', 'min:1'],
            ]);

            try {
                DB::transaction(function () use ($application, $payload) {
                    $mergedBySupply = [];
                    foreach ($payload['items'] as $item) {
                        $sid = (int) $item['id_supply'];
                        $mergedBySupply[$sid] = ($mergedBySupply[$sid] ?? 0) + (int) $item['quantity'];
                    }

                    foreach ($payload['items'] as $item) {
                        /** @var Supply $supply */
                        $supply = Supply::query()->lockForUpdate()->findOrFail((int) $item['id_supply']);
                        $qty = (int) $item['quantity'];
                        $stock = (int) ($supply->quanity ?? 0);

                        if ($stock < $qty) {
                            throw new \RuntimeException('Такого расходника нет на складе.');
                        }

                        $supply->quanity = $stock - $qty;
                        $supply->status_transfer = 'at_work';
                        $supply->save();

                        $transferPayload = [
                            'id_supply' => (int) $item['id_supply'],
                            'quantity' => $qty,
                            'quantity_delta' => -$qty,
                            'operation' => 'at_work',
                            'source_bucket' => 'stock',
                            'document_path' => null,
                        ];
                        if (Schema::hasColumn('transfer_operations', 'id_application')) {
                            $transferPayload['id_application'] = (int) $application->id;
                        }

                        TransferOperation::create($transferPayload);
                    }

                    if (Schema::hasTable('applications_has_supplies')) {
                        foreach ($mergedBySupply as $supplyId => $qty) {
                            $existing = DB::table('applications_has_supplies')
                                ->where('id_application', $application->id)
                                ->where('id_supply', $supplyId)
                                ->lockForUpdate()
                                ->first();
                            if ($existing) {
                                DB::table('applications_has_supplies')
                                    ->where('id', $existing->id)
                                    ->update([
                                        'supplies_quanity' => (int) $existing->supplies_quanity + $qty,
                                    ]);
                            } else {
                                DB::table('applications_has_supplies')->insert([
                                    'id_application' => $application->id,
                                    'id_supply' => $supplyId,
                                    'supplies_quanity' => $qty,
                                ]);
                            }
                        }
                    }
                });
            } catch (\RuntimeException $e) {
                return redirect()->back()->with('error', $e->getMessage());
            }

            return redirect()->route('applications.show', [
                'application' => $application->id,
                'skip_external_fetch' => 1,
            ])->with('success', 'Выбор утверждён, операции перемещения созданы.');
        }

        return redirect()->back()->with(
            'error',
            'Заявка не изменена: действие не распознано. Обновите страницу и повторите попытку.'
        );
    }

    public function updateWithoutId(Request $request)
    {
        return redirect()->back()->with(
            'error',
            'Не удалось выполнить действие: отсутствует ID заявки. Обновите страницу и повторите.'
        );
    }

    /**
     * Детали внешней заявки: при skip_external_fetch отдаём последний успешный снимок из кэша,
     * чтобы текст заявления не пропадал после сохранения комментария и других действий на странице.
     *
     * @return array{0: array<string, mixed>|null, 1: string|null}
     */
    private function resolveExternalDetailsForShow(
        Application $application,
        ExternalRequestDetailsFetcher $detailsFetcher,
        bool $skipExternalFetch
    ): array {
        if ($application->external_source !== 'external_requests' || ! is_numeric($application->external_id)) {
            return [null, null];
        }

        $externalId = (int) $application->external_id;
        $cacheKey = "external_request_details:{$externalId}";

        if ($skipExternalFetch) {
            $cached = Cache::get($cacheKey);

            return [is_array($cached) ? $cached : null, null];
        }

        try {
            $externalDetails = $detailsFetcher->fetchById($externalId);
            if (is_array($externalDetails)) {
                Cache::put($cacheKey, $externalDetails, now()->addHours(3));
            }

            return [$externalDetails, null];
        } catch (\Throwable $e) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                return [$cached, null];
            }

            return [null, $e->getMessage()];
        }
    }

    private function authorizeView(Application $application): void
    {
        // Все авторизованные сотрудники видят и открывают любую заявку.
    }

    /**
     * Инициатор: API сервера заявок (creator) или значение, сохранённое при входящем webhook.
     *
     * @param  array<string, mixed>|null  $externalDetails
     */
    private function resolveInitiatorLabel(Application $application, ?array $externalDetails): string
    {
        foreach (['creator', 'user_creator'] as $key) {
            $fromDetails = ExternalRequestPersonLabel::fromDetails($externalDetails, $key);
            if ($fromDetails !== '') {
                return $fromDetails;
            }
        }

        $stored = trim((string) ($application->external_initiator_name ?? ''));
        if ($stored !== '') {
            return $stored;
        }

        return '—';
    }

    /**
     * Дата заявки для списка и карточки: display_date из интеграции, иначе created_at.
     *
     * @param  array<string, mixed>|null  $externalDetails
     */
    private function resolveApplicationDisplayDate(Application $application, ?array $externalDetails = null): ?string
    {
        if ($application->display_date !== null) {
            return $application->display_date->format('d.m.Y');
        }

        $raw = $this->extractDisplayDateRaw($application, $externalDetails);
        if ($raw !== null) {
            try {
                return Carbon::parse($raw)->format('d.m.Y');
            } catch (\Throwable) {
                // fallback ниже
            }
        }

        return $application->created_at?->format('d.m.Y');
    }

    /**
     * @param  array<string, mixed>|null  $externalDetails
     */
    private function extractDisplayDateRaw(Application $application, ?array $externalDetails = null): ?string
    {
        if (is_array($externalDetails)) {
            $request = is_array($externalDetails['request'] ?? null) ? $externalDetails['request'] : $externalDetails;
            foreach ([$request['display_date'] ?? null, $externalDetails['display_date'] ?? null] as $value) {
                $normalized = $this->normalizeToString($value);
                if ($normalized !== '') {
                    return $normalized;
                }
            }
        }

        $snapshot = $application->external_inbound_snapshot;
        if (is_array($snapshot)) {
            $fromSnapshot = $this->normalizeToString($snapshot['display_date'] ?? null);
            if ($fromSnapshot !== '') {
                return $fromSnapshot;
            }
        }

        return null;
    }

    private function applyDisplayDateFromFilter($query, string $dateFrom): void
    {
        $query->whereRaw('DATE(COALESCE(applications.display_date, applications.created_at)) >= ?', [$dateFrom]);
    }

    private function applyDisplayDateToFilter($query, string $dateTo): void
    {
        $query->whereRaw('DATE(COALESCE(applications.display_date, applications.created_at)) <= ?', [$dateTo]);
    }

    private function shouldNotifyExternalStatus(Application $application): bool
    {
        return $application->external_source === 'external_requests' && is_numeric($application->external_id);
    }

    private function buildExternalNameFromDetails(array $details, int $externalId): string
    {
        $request = is_array($details['request'] ?? null) ? $details['request'] : $details;

        // Название заявки берём именно из `title`.
        // По твоему примеру title лежит в: external_details.request_layout.title
        // Дополнительно поддерживаем варианты, когда title может быть вложен иначе.
        $title = $this->normalizeToString($request['title'] ?? null);

        if ($title === '') {
            $rootLayout = is_array($details['request_layout'] ?? null) ? $details['request_layout'] : [];
            $title = $this->normalizeToString($rootLayout['title'] ?? null);
        }

        if ($title === '') {
            $layout = is_array($request['request_layout'] ?? null) ? $request['request_layout'] : [];
            $title = $this->normalizeToString($layout['title'] ?? null);
        }

        if ($title !== '') {
            return mb_substr(trim($title), 0, 50);
        }

        return 'Внешняя заявка #'.$externalId;
    }

    /**
     * Из `external_details.request_layout.cabinet` извлекаем номера кабинетов (name).
     *
     * @return array<string>
     */
    private function extractCabinetNamesFromExternalDetails(mixed $details): array
    {
        if (! is_array($details)) {
            return [];
        }

        $layout = $details['request_layout'] ?? null;
        if (! is_array($layout)) {
            return [];
        }

        $cabinet = $layout['cabinet'] ?? null;
        if ($cabinet === null) {
            return [];
        }

        $names = [];
        $pushName = function (mixed $item) use (&$names): void {
            if (! is_array($item)) {
                return;
            }
            $name = trim((string) ($item['name'] ?? ''));
            if ($name !== '') {
                $names[] = $name;
            }
        };

        if (is_array($cabinet)) {
            $keys = array_keys($cabinet);
            $isList = $keys === range(0, count($cabinet) - 1);
            if ($isList) {
                foreach ($cabinet as $item) {
                    $pushName($item);
                }
            } else {
                $pushName($cabinet);
            }
        }

        $names = array_values(array_unique($names));
        sort($names);

        return $names;
    }

    /**
     * Локальный кабинет по привязанному устройству + совпадение по имени из внешней заявки.
     * Числовой id кабинета из внешней системы не сопоставляем с cabinets.id.
     *
     * @return array<int>
     */
    private function resolveCabinetIdsForApplication(Application $application, ?array $externalDetails): array
    {
        $cabinetNames = $this->extractCabinetNamesFromExternalDetails($externalDetails);

        return array_values(array_unique(array_merge(
            $this->resolveCabinetIdsForSupplyByApplication($application),
            $this->resolveLocalCabinetIdsByExternalCabinetNames($cabinetNames),
        )));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function formatLinkedDevicePayload(?Device $device): ?array
    {
        if ($device === null) {
            return null;
        }

        return [
            'id' => $device->id,
            'inv' => $device->inv,
            'ip' => $device->ip,
            'serial_number' => $device->serial_number,
            'model' => $device->hardwareModel?->name ?? null,
            'maker' => $device->hardwareModel?->maker?->name ?? null,
            'type' => $device->hardwareModel?->type?->name ?? null,
            'cabinet_name' => $device->cabinet?->name ?? null,
        ];
    }

    /**
     * Локальные id кабинетов по имени из внешней заявки (точное и без учёта регистра / пробелов).
     *
     * @param  array<string>  $names
     * @return array<int>
     */
    private function resolveLocalCabinetIdsByExternalCabinetNames(array $names): array
    {
        $names = array_values(array_unique(array_filter(array_map(
            fn ($raw) => trim((string) $raw),
            $names,
        ), fn ($n) => $n !== '')));
        if ($names === []) {
            return [];
        }

        $cabinets = Cabinet::query()->whereNotNull('name')->get();
        $ids = [];
        foreach ($names as $n) {
            $cab = $cabinets->firstWhere('name', $n);
            if ($cab) {
                $ids[] = (int) $cab->id;

                continue;
            }
            $needle = mb_strtolower($n, 'UTF-8');
            $cab = $cabinets->first(fn (Cabinet $c) => mb_strtolower(trim((string) $c->name), 'UTF-8') === $needle);
            if ($cab) {
                $ids[] = (int) $cab->id;
            }
        }

        return array_values(array_unique($ids));
    }

    private function normalizeToString(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_scalar($value)) {
            return trim((string) $value);
        }
        if (! is_array($value)) {
            return '';
        }

        foreach (['name', 'title', 'label', 'value'] as $key) {
            if (isset($value[$key]) && is_scalar($value[$key])) {
                return trim((string) $value[$key]);
            }
        }

        $flatValues = [];
        foreach ($value as $item) {
            if (is_scalar($item)) {
                $itemValue = trim((string) $item);
                if ($itemValue !== '') {
                    $flatValues[] = $itemValue;
                }
            }
        }
        if ($flatValues !== []) {
            return implode(', ', $flatValues);
        }

        $json = json_encode($value, JSON_UNESCAPED_UNICODE);

        return is_string($json) ? $json : '';
    }

    private function resolveSuppliesForApplicationByCabinet(array $cabinetIds)
    {
        $allowedSupplyIds = $this->resolveAllowedSupplyIdsForCabinets($cabinetIds);
        if ($allowedSupplyIds === []) {
            // Кабинеты заданы, но по ним не удалось сузить список (нет устройств/моделей) —
            // не блокируем старшего: показываем все неархивные расходники, как при неизвестном кабинете.
            return Supply::query()
                ->with(['hardwareModel.maker'])
                ->notArchived()
                ->orderBy('id')
                ->get();
        }

        return Supply::query()
            ->with(['hardwareModel.maker'])
            ->whereIn('id', $allowedSupplyIds)
            ->notArchived()
            ->orderBy('id')
            ->get();
    }

    /**
     * Локальный источник кабинета для логики расходников (без внешних API).
     *
     * @return array<int>
     */
    private function resolveCabinetIdsForSupplyByApplication(Application $application): array
    {
        if (! is_numeric($application->id_devices)) {
            return [];
        }

        $cabinetId = Device::query()
            ->whereKey((int) $application->id_devices)
            ->value('id_cabinet');

        if (! is_numeric($cabinetId)) {
            return [];
        }

        return [(int) $cabinetId];
    }

    /**
     * По кабинетам заявки вычисляет допустимые расходники:
     * кабинет -> устройства -> модели устройств -> совместимые модели -> supplies.
     *
     * @return array<int>
     */
    private function resolveAllowedSupplyIdsForCabinets(array $cabinetIds): array
    {
        if ($cabinetIds === []) {
            // Fallback: если кабинет заявки не определён локально, не блокируем выбор полностью.
            // Берём все неархивные расходники.
            return Supply::query()
                ->notArchived()
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        $deviceModelIds = Device::query()
            ->notArchived()
            ->whereIn('id_cabinet', $cabinetIds)
            ->whereNotNull('id_model')
            ->pluck('id_model')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($deviceModelIds === []) {
            return [];
        }

        // Совместимость учитываем в обе стороны.
        $relatedForward = DB::table('hardware_has_hardware')
            ->whereIn('id_model_device', $deviceModelIds)
            ->pluck('id_model_supplies')
            ->map(fn ($id) => (int) $id)
            ->all();

        $relatedBackward = DB::table('hardware_has_hardware')
            ->whereIn('id_model_supplies', $deviceModelIds)
            ->pluck('id_model_device')
            ->map(fn ($id) => (int) $id)
            ->all();

        $allModelIds = collect(array_merge($deviceModelIds, $relatedForward, $relatedBackward))
            ->filter(fn ($id) => is_int($id) && $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($allModelIds === []) {
            return [];
        }

        return Supply::query()
            ->whereIn('id_model', $allModelIds)
            ->notArchived()
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @throws \RuntimeException
     */
    private function unlinkSupplyFromApplication(Application $application, int $supplyId, ?int $quantity = null): void
    {
        DB::transaction(function () use ($application, $supplyId, $quantity) {
            $linkedQty = 0;
            $pivotId = null;

            if (Schema::hasTable('applications_has_supplies')) {
                $pivotRow = DB::table('applications_has_supplies')
                    ->where('id_application', $application->id)
                    ->where('id_supply', $supplyId)
                    ->lockForUpdate()
                    ->first();
                if ($pivotRow) {
                    $linkedQty = (int) $pivotRow->supplies_quanity;
                    $pivotId = (int) $pivotRow->id;
                }
            }

            if ($linkedQty < 1 && Schema::hasColumn('transfer_operations', 'id_application')) {
                $linkedQty = (int) TransferOperation::query()
                    ->where('id_application', $application->id)
                    ->where('id_supply', $supplyId)
                    ->where('operation', 'at_work')
                    ->sum('quantity');
            }

            if ($linkedQty < 1) {
                throw new \RuntimeException('Этот расходный материал не прикреплён к заявке.');
            }

            $qty = $quantity ?? $linkedQty;
            if ($qty < 1 || $qty > $linkedQty) {
                throw new \RuntimeException('Некорректное количество для отвязки.');
            }

            /** @var Supply $supply */
            $supply = Supply::query()->lockForUpdate()->findOrFail($supplyId);
            $balances = SupplyBucketBalances::mapBySupplyId([$supplyId]);
            $atWork = (int) ($balances[$supplyId]['at_work'] ?? 0);
            if ($atWork < $qty) {
                throw new \RuntimeException(
                    'Нельзя отвязать расходник: часть количества уже списана или утилизирована.'
                );
            }

            $supply->quanity = (int) ($supply->quanity ?? 0) + $qty;
            $remainingAtWork = $atWork - $qty;
            $writtenOff = (int) ($balances[$supplyId]['written_off'] ?? 0);
            $disposed = (int) ($balances[$supplyId]['disposed_of'] ?? 0);
            if ($remainingAtWork <= 0 && $writtenOff <= 0 && $disposed <= 0) {
                $supply->status_transfer = 'keeping';
            } elseif ($remainingAtWork > 0) {
                $supply->status_transfer = 'at_work';
            }
            $supply->save();

            if (Schema::hasColumn('transfer_operations', 'id_application')) {
                $remaining = $qty;
                $ops = TransferOperation::query()
                    ->where('id_application', $application->id)
                    ->where('id_supply', $supplyId)
                    ->where('operation', 'at_work')
                    ->orderByDesc('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($ops as $op) {
                    if ($remaining <= 0) {
                        break;
                    }
                    $opQty = (int) ($op->quantity ?? 0);
                    if ($opQty <= 0) {
                        $op->delete();

                        continue;
                    }
                    if ($opQty <= $remaining) {
                        $op->delete();
                        $remaining -= $opQty;

                        continue;
                    }
                    $newQty = $opQty - $remaining;
                    $op->update([
                        'quantity' => $newQty,
                        'quantity_delta' => -$newQty,
                    ]);
                    $remaining = 0;
                }
            }

            if ($pivotId !== null) {
                $newPivotQty = $linkedQty - $qty;
                if ($newPivotQty <= 0) {
                    DB::table('applications_has_supplies')->where('id', $pivotId)->delete();
                } else {
                    DB::table('applications_has_supplies')
                        ->where('id', $pivotId)
                        ->update(['supplies_quanity' => $newPivotQty]);
                }
            }

            try {
                activity()
                    ->causedBy(auth()->user())
                    ->performedOn($supply)
                    ->withProperties([
                        'application_id' => (int) $application->id,
                        'supply_id' => $supplyId,
                        'quantity' => $qty,
                    ])
                    ->log('Расходный материал отвязан от заявки');
            } catch (\Throwable) {
            }
        });
    }

    /**
     * Расходники заявки: связь applications_has_supplies; при отсутствии строк — операции с id_application.
     *
     * @return list<array{
     *     transfer_operation_id: int|null,
     *     supply_id: int|null,
     *     name: string,
     *     maker: string|null,
     *     type: string|null,
     *     quantity: int|null,
     *     operation: string,
     *     operation_label: string
     * }>
     */
    private function resolveAttachedSuppliesForApplication(Application $application): array
    {
        if (Schema::hasTable('applications_has_supplies')) {
            $pivotRows = DB::table('applications_has_supplies')
                ->where('id_application', $application->id)
                ->orderBy('id')
                ->get();

            if ($pivotRows->isNotEmpty()) {
                $supplyIds = $pivotRows->pluck('id_supply')->map(fn ($id) => (int) $id)->unique()->all();
                $supplies = Supply::query()
                    ->whereIn('id', $supplyIds)
                    ->with(['hardwareModel.maker', 'hardwareModel.type'])
                    ->get()
                    ->keyBy('id');
                Supply::hydrateBucketBalancesForCollection($supplies->values());

                return $pivotRows->map(function ($row) use ($supplies) {
                    $supply = $supplies->get((int) $row->id_supply);

                    return [
                        'transfer_operation_id' => null,
                        'supply_id' => (int) $row->id_supply,
                        'name' => $supply?->name ?? '—',
                        'maker' => $supply?->hardwareModel?->maker?->name,
                        'type' => $supply?->hardwareModel?->type?->name,
                        'quantity' => (int) $row->supplies_quanity,
                        'operation' => 'linked',
                        'operation_label' => 'Привязано',
                    ];
                })->values()->all();
            }
        }

        if (Schema::hasColumn('transfer_operations', 'id_application')) {
            $ops = TransferOperation::query()
                ->where('id_application', $application->id)
                ->with(['supply.hardwareModel.maker', 'supply.hardwareModel.type'])
                ->orderByDesc('id')
                ->get();

            if ($ops->isNotEmpty()) {
                return $ops->map(function (TransferOperation $op) {
                    $supply = $op->supply;

                    return [
                        'transfer_operation_id' => (int) $op->id,
                        'supply_id' => $op->id_supply !== null ? (int) $op->id_supply : null,
                        'name' => $supply?->name ?? '—',
                        'maker' => $supply?->hardwareModel?->maker?->name,
                        'type' => $supply?->hardwareModel?->type?->name,
                        'quantity' => $op->quantity !== null ? (int) $op->quantity : null,
                        'operation' => (string) $op->operation,
                        'operation_label' => TransferOperation::OPERATIONS[$op->operation] ?? (string) $op->operation,
                    ];
                })->values()->all();
            }
        }

        return [];
    }
}
