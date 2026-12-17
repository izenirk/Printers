<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Устройство (принтер/МФУ): инвентарь, сеть, кабинет, модель; архив и снимки мониторинга тонера. */
class Device extends Model
{
    public const STATUS_TRANSFER_LABELS = [
        'keeping' => 'Хранение',
        'at_work' => 'В работе',
        'written_off' => 'Списан',
        'disposed_of' => 'Утилизирован',
    ];

    public const STATUS_WORK_LABELS = [
        'in_repair' => 'В ремонте',
        'on_work' => 'В работе',
    ];

    protected $fillable = [
        'inv', 'ip', 'serial_number', 'login', 'password', 'mac_address',
        'status_transfer', 'status_work', 'id_cabinet', 'id_model',
        'archived_at',
    ];

    protected $casts = [
        'inv' => 'string',
        'password' => 'encrypted',
        'archived_at' => 'datetime',
        'monitoring_toner_last_ok' => 'array',
        'monitoring_toner_last_ok_at' => 'datetime',
    ];

    protected $hidden = [
        'password',
    ];

    public function scopeNotArchived($query)
    {
        return $query->whereNull('archived_at');
    }



    /**
     * Только устройства с непустым IP (после trim).
     */
    public function scopeWithFilledIp($query)
    {
        return $query->whereNotNull('ip')
            ->whereRaw("TRIM(ip) <> ''");
    }

    /**
     * Сортировка для выпадающих списков: сначала кабинет, затем инв. номер.
     */
    public function scopeOrderedByCabinet(Builder $query): Builder
    {
        return $query
            ->leftJoin('cabinets', 'devices.id_cabinet', '=', 'cabinets.id')
            ->orderBy('cabinets.name')
            ->orderBy('devices.inv')
            ->select('devices.*');
    }

    /**
     * Строка для таблицы мониторинга (ожидаемые ключи как у прежнего списка из сессии).
     *
     * @return array<string, mixed>
     */
    public function toMonitoringRow(): array
    {
        $namePart = $this->hardwareModel?->name ?? '';
        $makerPart = $this->hardwareModel?->maker?->name ?? '';
        $modelName = trim($makerPart.' '.$namePart) ?: '—';

        $stored = $this->monitoringTonerPayloadFromStoredLastOk();
        $monitoringTonerInitial = null;
        if ($stored !== null) {
            $monitoringTonerInitial = [
                'toner' => $stored['toner'],
                'error' => null,
                'device_errors' => $stored['device_errors'] ?? [],
                'checked_at' => $stored['checked_at'] ?? null,
            ];
        }

        return [
            'id' => $this->id,
            'ip' => trim((string) $this->ip),
            'model' => $modelName,
            'cabinet' => $this->cabinet?->name ?? '—',
            'sysDescr' => '—',
            'sysName' => '—',
            'discovered_at' => ($this->updated_at ?? $this->created_at)?->format('d.m.Y') ?? '—',
            'monitoring_last_updated_at' => $this->monitoring_toner_last_ok_at?->format('d.m.Y H:i') ?? '—',
            'username' => $this->login ?? '',
            'password' => $this->password ?? '',
            'monitoring_toner_initial' => $monitoringTonerInitial,
        ];
    }

    public function statusTransferLabel(): string
    {
        return self::STATUS_TRANSFER_LABELS[$this->status_transfer] ?? (string) $this->status_transfer;
    }

    public function statusWorkLabel(): string
    {
        return self::STATUS_WORK_LABELS[$this->status_work] ?? (string) $this->status_work;
    }

    public function cabinet(): BelongsTo
    {
        return $this->belongsTo(Cabinet::class, 'id_cabinet');
    }

    public function hardwareModel(): BelongsTo
    {
        return $this->belongsTo(HardwareModel::class, 'id_model');
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class, 'id_devices');
    }

    /**
     * Заявки, относящиеся к устройству: явная привязка, инв. номер во входящем снимке внешней заявки,
     * операции по совместимым расходникам (без привязки к другому устройству).
     *
     * @return Builder<Application>
     */
    public function relatedApplicationsQuery(): Builder
    {
        $deviceId = (int) $this->id;
        $inv = trim((string) $this->inv);
        $compatibleSupplyIds = $this->compatibleSupplies()
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return Application::query()->where(function ($q) use ($deviceId, $inv, $compatibleSupplyIds) {
            $q->where('id_devices', $deviceId);

            if ($inv !== '') {
                $escapedInv = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $inv);
                $q->orWhere(function ($sub) use ($escapedInv) {
                    $sub->whereNull('id_devices')
                        ->whereNotNull('external_inbound_snapshot')
                        ->where('external_inbound_snapshot', 'like', '%'.$escapedInv.'%');
                });
            }

            if ($compatibleSupplyIds !== [] && Schema::hasColumn('transfer_operations', 'id_application')) {
                $q->orWhere(function ($sub) use ($compatibleSupplyIds, $deviceId) {
                    $sub->where(function ($link) use ($deviceId) {
                        $link->whereNull('id_devices')
                            ->orWhere('id_devices', $deviceId);
                    })->whereExists(function ($exists) use ($compatibleSupplyIds) {
                        $exists->selectRaw('1')
                            ->from('transfer_operations')
                            ->whereColumn('transfer_operations.id_application', 'applications.id')
                            ->whereIn('transfer_operations.id_supply', $compatibleSupplyIds)
                            ->whereNotNull('transfer_operations.id_application');
                    });
                });
            }
        });
    }

    /**
     * Поиск устройства по инв. номеру во входящем webhook (data / request_layout).
     * Автопривязка только при единственном совпадении.
     */
    public static function resolveIdFromInboundPayload(array $payload): ?int
    {
        $candidates = self::extractStringValuesFromPayloadNodes([
            $payload['data'] ?? null,
            $payload['request_layout'] ?? null,
        ]);
        if ($candidates === []) {
            return null;
        }

        $devices = self::query()
            ->notArchived()
            ->whereNotNull('inv')
            ->get(['id', 'inv']);

        $matchedIds = collect();
        foreach ($candidates as $candidate) {
            foreach ($devices as $device) {
                $inv = trim((string) $device->inv);
                if ($inv === '') {
                    continue;
                }
                if ($candidate === $inv || (mb_strlen($candidate) >= 4 && str_contains($candidate, $inv))) {
                    $matchedIds->push((int) $device->id);
                }
            }
        }

        $unique = $matchedIds->map(fn ($id) => (int) $id)->unique()->values();

        return $unique->count() === 1 ? $unique->first() : null;
    }

    /**
     * @param  array<int, mixed>  $nodes
     * @return array<int, string>
     */
    private static function extractStringValuesFromPayloadNodes(array $nodes): array
    {
        $out = [];
        $walk = function (mixed $node) use (&$walk, &$out): void {
            if (is_string($node)) {
                $t = trim($node);
                if ($t !== '') {
                    $out[] = $t;
                }

                return;
            }
            if (! is_array($node)) {
                return;
            }
            foreach ($node as $value) {
                $walk($value);
            }
        };
        foreach ($nodes as $node) {
            $walk($node);
        }

        return array_values(array_unique($out));
    }

    public function tonerReadings(): HasMany
    {
        return $this->hasMany(TonerReading::class);
    }

    /**
     * Последний удачный снимок тонера для API мониторинга (без поля error).
     *
     * @return array{toner: string, error: null, device_errors: array<int, array<string, mixed>>}|null
     */
    public function monitoringTonerPayloadFromStoredLastOk(): ?array
    {
        $ok = $this->monitoring_toner_last_ok;
        if (! is_array($ok)) {
            return null;
        }
        $toner = $ok['toner'] ?? null;
        if (! self::hasMeaningfulTonerValue($toner)) {
            return null;
        }

        return [
            'toner' => (string) $toner,
            'error' => null,
            'device_errors' => is_array($ok['device_errors'] ?? null) ? $ok['device_errors'] : [],
            'checked_at' => $this->monitoring_toner_last_ok_at?->format('d.m.Y H:i'),
        ];
    }

    /**
     * Кэш (или отсутствие) + запас из БД для периодического обновления таблицы.
     *
     * @param  array<string, mixed>|null  $cacheEntry
     * @return array<string, mixed>|null
     */
    public function resolveMonitoringTonerPayload(?array $cacheEntry): ?array
    {
        if (is_array($cacheEntry) && self::hasMeaningfulTonerValue($cacheEntry['toner'] ?? null)) {
            return $cacheEntry;
        }
        $fromDb = $this->monitoringTonerPayloadFromStoredLastOk();
        if ($fromDb !== null) {
            return $fromDb;
        }
        if (is_array($cacheEntry)) {
            return $cacheEntry;
        }

        return null;
    }

    /**
     * Зафиксировать результат опроса: время последнего обновления — всегда; уровень тонера — только при успехе.
     *
     * @param  array{toner?: string|null, device_errors?: array}  $payload
     */
    public function updateMonitoringTonerLastOk(array $payload): void
    {
        $updates = [
            'monitoring_toner_last_ok_at' => now(),
        ];

        $toner = $payload['toner'] ?? null;
        if (self::hasMeaningfulTonerValue($toner)) {
            $updates['monitoring_toner_last_ok'] = [
                'toner' => (string) $toner,
                'device_errors' => is_array($payload['device_errors'] ?? null) ? $payload['device_errors'] : [],
            ];
        }

        self::query()->whereKey($this->id)->update($updates);
    }

    private static function hasMeaningfulTonerValue(mixed $toner): bool
    {
        if (! is_string($toner)) {
            return false;
        }
        $value = trim($toner);
        if ($value === '' || $value === '—' || $value === '-') {
            return false;
        }

        // Значения вида "K: —" или "C: — M: — Y: — K: —" считаем отсутствием данных.
        $withoutSpaces = preg_replace('/\s+/u', '', $value);
        if ($withoutSpaces === null) {
            return true;
        }
        if (preg_match('/^(?:[A-Za-zА-Яа-яЁё]+:[—-])(?:[A-Za-zА-Яа-яЁё]+:[—-])*$/u', $withoutSpaces) === 1) {
            return false;
        }

        return true;
    }

    public function compatibleSupplies()
    {
        if (! $this->id_model) {
            return collect();
        }
        $model = $this->hardwareModel;
        if (! $model) {
            return collect();
        }
        // Как в ApplicationController::resolveSupplyIdsForCabinets: связь в обе стороны (pivot не симметричен в данных).
        $mid = (int) $model->id;
        $forward = DB::table('hardware_has_hardware')
            ->where('id_model_device', $mid)
            ->pluck('id_model_supplies')
            ->map(fn ($id) => (int) $id)
            ->all();
        $backward = DB::table('hardware_has_hardware')
            ->where('id_model_supplies', $mid)
            ->pluck('id_model_device')
            ->map(fn ($id) => (int) $id)
            ->all();
        $relatedIds = collect(array_merge([$mid], $forward, $backward))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();

        return Supply::whereIn('id_model', $relatedIds)->whereNull('archived_at')->get();
    }

    /**
     * Строка для CSV/PDF: совместимые расходники с положительным остатком по полю quanity (без фильтра по status_transfer).
     */
    public function suppliesReportSummary(): string
    {
        $this->loadMissing('hardwareModel');
        $supplies = $this->compatibleSupplies();
        if ($supplies->isEmpty()) {
            return '';
        }
        $supplies->load(['hardwareModel.maker', 'hardwareModel.type']);
        Supply::hydrateBucketBalancesForCollection($supplies);
        $parts = [];
        foreach ($supplies as $s) {
            $qty = (int) ($s->quanity ?? 0);
            if ($qty < 1) {
                continue;
            }
            $hm = $s->hardwareModel;
            $label = $hm
                ? trim((string) (($hm->maker?->name ? $hm->maker->name.' ' : '').($hm->name ?? '')))
                : '';
            if ($label === '') {
                $label = 'РН #'.$s->id;
            }
            $parts[] = $label.' — '.$qty.' шт.';
        }

        return implode('; ', $parts);
    }
}
