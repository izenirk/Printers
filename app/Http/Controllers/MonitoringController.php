<?php

namespace App\Http\Controllers;

use App\Models\Cabinet;
use App\Models\Device;
use App\Models\HardwareModel;
use App\Models\Type;
use App\Services\MonitoringTonerFetchService;
use App\Services\SnmpDeviceDiscovery;
use App\Services\TonerReadingFromMonitoringRecorder;
use App\Support\FilterProps;
use App\Support\SpaPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Мониторинг: список устройств к опросу, SNMP/тонер, кэш и запись показаний. */
class MonitoringController extends Controller
{
    /**
     * Список мониторинга: неархивные устройства из таблицы devices с заполненным IP.
     */
    public function index(Request $request)
    {
        $query = Device::query()
            ->with(['hardwareModel.maker', 'cabinet'])
            ->notArchived()
            ->withFilledIp();

        if ($request->filled('filter_model') && ctype_digit((string) $request->filter_model)) {
            $query->where('id_model', (int) $request->filter_model);
        }
        if ($request->filled('filter_cabinet') && ctype_digit((string) $request->filter_cabinet)) {
            $query->where('id_cabinet', (int) $request->filter_cabinet);
        }
        if ($request->filled('search')) {
            $needle = trim((string) $request->input('search'));
            $query->where(function ($q) use ($needle) {
                $q->where('devices.ip', 'like', "%{$needle}%")
                    ->orWhere('devices.inv', 'like', "%{$needle}%")
                    ->orWhere('devices.serial_number', 'like', "%{$needle}%")
                    ->orWhereHas('hardwareModel', fn ($hm) => $hm->where('name', 'like', "%{$needle}%"))
                    ->orWhereHas('cabinet', fn ($c) => $c->where('name', 'like', "%{$needle}%"));
            });
        }

        $sort = $request->get('sort', 'inv');
        $dir = strtolower((string) $request->get('dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        $allowedSort = ['inv', 'ip', 'model', 'cabinet', 'last_update'];
        if (! in_array($sort, $allowedSort, true)) {
            $sort = 'inv';
            $dir = 'asc';
        }

        if ($sort === 'model') {
            $query->leftJoin('hardware_models', 'devices.id_model', '=', 'hardware_models.id')
                ->select('devices.*')
                ->orderBy('hardware_models.name', $dir);
        } elseif ($sort === 'cabinet') {
            $query->leftJoin('cabinets', 'devices.id_cabinet', '=', 'cabinets.id')
                ->select('devices.*')
                ->orderBy('cabinets.name', $dir);
        } elseif ($sort === 'last_update') {
            $query->orderByRaw('(devices.monitoring_toner_last_ok_at IS NULL) '.($dir === 'desc' ? 'ASC' : 'DESC'))
                ->orderBy('devices.monitoring_toner_last_ok_at', $dir);
        } elseif ($sort === 'ip') {
            $query->orderBy('devices.ip', $dir);
        } else {
            $query->orderBy('devices.inv', $dir);
        }

        $discoveries = $query->get()
            ->map(fn (Device $d) => $d->toMonitoringRow())
            ->all();

        $cabinets = Cabinet::orderBy('name')->get();
        $models = HardwareModel::with('maker', 'type')
            ->whereHas('type', fn ($q) => $q->where('category', Type::CATEGORY_DEVICE))
            ->orderBy('name')
            ->get();

        $defaultFilters = [
            'filter_model' => '',
            'filter_cabinet' => '',
            'search' => '',
            'sort' => 'inv',
            'dir' => 'asc',
        ];

        return SpaPage::render('Monitoring/Index', [
            'discoveries' => $discoveries,
            'cabinets' => $cabinets,
            'models' => $models,
            'filters' => FilterProps::strings($request, ['filter_model', 'filter_cabinet', 'search', 'sort', 'dir'], $defaultFilters),
            'urls' => [
                'toner' => route('monitoring.toner'),
                'tonerCachedBulk' => route('monitoring.toner-cached-bulk'),
                'discover' => route('monitoring.discover'),
            ],
        ]);
    }

    /**
     * Опрос по SNMP: устройство с таким IP должно существовать в разделе «Устройства».
     * Сохраняются логин/пароль веб-интерфейса принтера (поля login / password), если указаны.
     */
    public function discover(Request $request): JsonResponse
    {
        $request->validate([
            'ip' => ['required', 'string', 'max:255'],
            'community' => ['nullable', 'string', 'max:64'],
            'username' => ['nullable', 'string', 'max:20'],
            'password' => ['nullable', 'string', 'max:50'],
        ]);

        $ip = trim($request->input('ip'));
        if ($ip === '') {
            return response()->json([
                'success' => false,
                'message' => 'Введите IP-адрес устройства.',
            ], 422);
        }

        $device = Device::query()
            ->with(['hardwareModel.maker', 'cabinet'])
            ->notArchived()
            ->withFilledIp()
            ->whereRaw('TRIM(ip) = ?', [$ip])
            ->first();

        if (! $device) {
            return response()->json([
                'success' => false,
                'message' => 'Устройство с таким IP не найдено в разделе «Устройства» или у записи не заполнен IP. Сначала добавьте устройство и укажите IP.',
            ], 422);
        }

        try {
            $discovery = app(SnmpDeviceDiscovery::class);
            $community = trim((string) $request->input('community', ''));
            if ($community !== '') {
                $discovery->setCommunity($community);
            }
            if ($request->filled('timeout')) {
                $discovery->setTimeout((int) $request->input('timeout'));
            }
            $result = $discovery->discover($ip);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }

        if ($result['model'] === null && $result['sysDescr'] === null && empty($result['raw'])) {
            return response()->json([
                'success' => false,
                'message' => 'Не удалось получить данные по SNMP. Проверьте IP, доступность устройства и community string.',
            ], 422);
        }

        $username = trim((string) $request->input('username', ''));
        $password = trim((string) $request->input('password', ''));

        $updates = [];
        if ($username !== '') {
            $updates['login'] = $username;
        }
        if ($password !== '') {
            $updates['password'] = $password;
        }
        if ($updates !== []) {
            $device->update($updates);
        }

        $row = $device->fresh(['hardwareModel.maker', 'cabinet'])->toMonitoringRow();

        return response()->json([
            'success' => true,
            'row' => $row,
        ]);
    }

    /**
     * Получить уровень тонера (синхронно по одному устройству). Массовое обновление в интерфейсе — цепочка таких запросов.
     */
    public function toner(Request $request): JsonResponse
    {
        $request->validate([
            'ip' => ['required', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:500'],
            'community' => ['nullable', 'string', 'max:64'],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
        ]);

        $ip = trim($request->input('ip'));
        $model = trim((string) $request->input('model', ''));
        $username = trim((string) $request->input('username', ''));
        $password = trim((string) $request->input('password', ''));
        $community = trim((string) $request->input('community', 'public'));

        $device = Device::query()
            ->notArchived()
            ->withFilledIp()
            ->whereRaw('TRIM(ip) = ?', [$ip])
            ->first();

        $cacheKey = "monitoring_toner_latest:{$ip}";

        $payload = app(MonitoringTonerFetchService::class)->fetch($ip, $model, $username, $password, $community);

        if ($device !== null) {
            $device->updateMonitoringTonerLastOk($payload);
            $device->refresh();
        }

        $payload = $this->withCheckedAt($payload, $device, true);

        Cache::put($cacheKey, $payload, now()->addSeconds((int) config('monitoring.toner_cache_ttl_seconds')));

        TonerReadingFromMonitoringRecorder::record($device, $ip, $model, $payload);

        if ($payload['error'] !== null && ($payload['toner'] ?? null) === null) {
            $fallback = $device?->monitoringTonerPayloadFromStoredLastOk();
            if ($fallback !== null) {
                return response()->json($fallback);
            }
            $isXerox = stripos($model, 'xerox') !== false;
            $isBrother = stripos($model, 'brother') !== false;
            $isHpDesignJet = \App\Services\Mon\HpDesignJetInkService::isSupportedModel($model);
            $isCanon = \App\Services\Mon\CanonSnmpTonerService::isSupportedModel($model);
            if ($isXerox || $isBrother || $isHpDesignJet || $isCanon) {
                return response()->json($payload, 500);
            }
        }

        return response()->json($payload);
    }

    /**
     * Одним запросом вернуть актуальные из кэша ответы тонера для списка IP (без SNMP).
     * Уменьшает число HTTP-запросов при периодическом обновлении страницы мониторинга.
     */
    public function tonerCachedBulk(Request $request): JsonResponse
    {
        $request->validate([
            'ips' => ['required', 'array', 'min:1'],
            'ips.*' => ['required', 'string', 'max:255'],
        ]);

        $results = [];
        foreach ($request->input('ips', []) as $ipRaw) {
            $ip = trim((string) $ipRaw);
            if ($ip === '') {
                continue;
            }
            $device = Device::query()
                ->notArchived()
                ->withFilledIp()
                ->whereRaw('TRIM(ip) = ?', [$ip])
                ->first([
                    'id',
                    'ip',
                    'monitoring_toner_last_ok',
                    'monitoring_toner_last_ok_at',
                ]);
            if ($device === null) {
                continue;
            }
            $cacheKey = "monitoring_toner_latest:{$ip}";
            $cached = Cache::get($cacheKey);
            $resolved = $device->resolveMonitoringTonerPayload(is_array($cached) ? $cached : null);
            if ($resolved !== null) {
                $results[$ip] = $this->withCheckedAt($resolved, $device, false);
            }
        }

        return response()->json(['results' => $results]);
    }

    private function hasMeaningfulTonerValue(mixed $toner): bool
    {
        if (! is_string($toner)) {
            return false;
        }
        $value = trim($toner);
        if ($value === '' || $value === '—' || $value === '-') {
            return false;
        }
        $withoutSpaces = preg_replace('/\s+/u', '', $value);
        if ($withoutSpaces === null) {
            return true;
        }

        return preg_match('/^(?:[A-Za-zА-Яа-яЁё]+:[—-])(?:[A-Za-zА-Яа-яЁё]+:[—-])*$/u', $withoutSpaces) !== 1;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function withCheckedAt(array $payload, ?Device $device, bool $forceNow = false): array
    {
        if ($forceNow) {
            $payload['checked_at'] = now()->format('d.m.Y H:i');

            return $payload;
        }

        if ($device?->monitoring_toner_last_ok_at !== null) {
            $payload['checked_at'] = $device->monitoring_toner_last_ok_at->format('d.m.Y H:i');

            return $payload;
        }

        $existing = trim((string) ($payload['checked_at'] ?? ''));
        if ($existing !== '') {
            return $payload;
        }

        $payload['checked_at'] = now()->format('d.m.Y H:i');

        return $payload;
    }
}
