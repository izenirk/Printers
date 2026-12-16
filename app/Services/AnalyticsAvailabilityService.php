<?php

namespace App\Services;

use App\Models\Cabinet;
use App\Models\Device;
use App\Models\Supply;
use App\Models\TransferOperation;
use App\Models\Type;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class AnalyticsAvailabilityService
{
    private const CONSUMPTION_OPS = ['at_work', 'written_off', 'disposed_of'];

    private const DAYS_PER_MONTH = 30.0;

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function build(array $filters): array
    {
        $historyFrom = Carbon::parse((string) $filters['history_date_from'])->startOfDay();
        $historyTo = Carbon::parse((string) $filters['history_date_to'])->endOfDay();
        $historyDays = max(1, $historyFrom->diffInDays($historyTo) + 1);
        $historyMonths = $historyDays / self::DAYS_PER_MONTH;
        $forecastMonths = max(1, (int) ($filters['forecast_months'] ?? 1));

        $suppliesQuery = Supply::query()
            ->with(['hardwareModel.maker', 'hardwareModel.type'])
            ->notArchived()
            ->orderBy('id');
        if (! empty($filters['supply_id'])) {
            $suppliesQuery->where('id', (int) $filters['supply_id']);
        }
        if (! empty($filters['type_id'])) {
            $suppliesQuery->whereHas('hardwareModel', fn ($query) => $query->where('id_type', (int) $filters['type_id']));
        }
        $supplies = $suppliesQuery->get();
        $supplyIds = $supplies->pluck('id')->map(fn ($id) => (int) $id)->all();

        $devicesForFilters = Device::query()
            ->with(['hardwareModel.maker', 'cabinet'])
            ->notArchived()
            ->withFilledIp()
            ->orderedByCabinet()
            ->get();

        $cabinets = Cabinet::query()->orderBy('name')->get(['id', 'name']);
        $supplyTypes = Type::query()
            ->where('category', Type::CATEGORY_SUPPLY)
            ->orderBy('name')
            ->get(['id', 'name']);

        if ($supplyIds === []) {
            return [
                'filters' => $filters,
                'summary' => $this->emptySummary($historyMonths, $forecastMonths),
                'charts' => ['forecast' => null],
                'table' => [],
                'supplies' => [],
                'supplyTypes' => $supplyTypes,
                'devices' => $this->devicesPayload($devicesForFilters),
                'cabinets' => $cabinets,
            ];
        }

        $consumptionBySupply = TransferOperation::query()
            ->selectRaw('id_supply, SUM(quantity) as consumed_total')
            ->whereIn('id_supply', $supplyIds)
            ->whereIn('operation', self::CONSUMPTION_OPS)
            ->whereBetween('created_at', [$historyFrom, $historyTo])
            ->groupBy('id_supply')
            ->pluck('consumed_total', 'id_supply');

        $linkedDevicesMap = $this->supplyDevicesMap($supplies, $filters, $historyFrom, $historyTo);
        $q = mb_strtolower(trim((string) ($filters['q'] ?? '')));

        $rows = [];
        foreach ($supplies as $supply) {
            $supplyId = (int) $supply->id;
            $currentBalance = (int) ($supply->quanity ?? 0);
            $consumed = (int) ($consumptionBySupply[$supplyId] ?? 0);
            $avgMonthly = $consumed / $historyMonths;
            $forecastConsumption = $avgMonthly * $forecastMonths;
            $projectedBalance = $currentBalance - $forecastConsumption;
            $coverageMonths = $avgMonthly > 0 ? ($currentBalance / $avgMonthly) : null;

            $devices = $linkedDevicesMap[$supplyId] ?? [];
            if ((! empty($filters['device_id']) || ! empty($filters['cabinet_id'])) && $devices === []) {
                continue;
            }
            $searchBlob = mb_strtolower(
                $this->supplyModelLabel($supply).' '
                .$this->supplyTypeLabel($supply).' '
                .implode(' ', array_column($devices, 'search_blob'))
            );
            if ($q !== '' && ! str_contains($searchBlob, $q)) {
                continue;
            }

            $rows[] = [
                'supply_id' => $supplyId,
                'supply_label' => $this->supplyModelLabel($supply),
                'supply_type' => $this->supplyTypeLabel($supply),
                'current_balance' => $currentBalance,
                'consumed_total' => $consumed,
                'avg_monthly' => round($avgMonthly, 2),
                'forecast_consumption' => round($forecastConsumption, 2),
                'projected_balance' => round($projectedBalance, 2),
                'coverage_months' => $coverageMonths !== null ? round($coverageMonths, 1) : null,
                'risk_level' => $this->riskLevel($projectedBalance, $avgMonthly),
                'devices' => array_values(array_map(function (array $d) {
                    unset($d['search_blob']);

                    return $d;
                }, $devices)),
                'devices_count' => count($devices),
            ];
        }

        $rows = $this->sortRows($rows, $filters);

        return [
            'filters' => $filters,
            'summary' => $this->summary($rows, $historyMonths, $forecastMonths),
            'charts' => [
                'forecast' => $this->forecastChart($rows, $filters, $forecastMonths),
            ],
            'table' => $rows,
            'supplies' => $supplies->map(fn (Supply $s) => [
                'id' => (int) $s->id,
                'label' => $this->supplySelectLabel($s),
            ])->values()->all(),
            'supplyTypes' => $supplyTypes,
            'devices' => $this->devicesPayload($devicesForFilters),
            'cabinets' => $cabinets,
        ];
    }

    /**
     * @param  Collection<int, Supply>  $supplies
     * @param  array<string, mixed>  $filters
     * @return array<int, list<array<string, mixed>>>
     */
    private function supplyDevicesMap(Collection $supplies, array $filters, Carbon $historyFrom, Carbon $historyTo): array
    {
        $supplyIds = $supplies->pluck('id')->map(fn ($id) => (int) $id)->all();
        $map = [];

        $devicesQuery = Device::query()
            ->with(['hardwareModel.maker', 'cabinet'])
            ->notArchived()
            ->withFilledIp();
        if (! empty($filters['device_id'])) {
            $devicesQuery->where('id', (int) $filters['device_id']);
        } elseif (! empty($filters['cabinet_id'])) {
            $devicesQuery->where('id_cabinet', (int) $filters['cabinet_id']);
        }
        $devices = $devicesQuery->get();
        foreach ($devices as $device) {
            $payload = $this->devicePayload($device);
            foreach ($device->compatibleSupplies() as $compatibleSupply) {
                $sid = (int) $compatibleSupply->id;
                if (! in_array($sid, $supplyIds, true)) {
                    continue;
                }
                $map[$sid][$payload['id']] = $payload;
            }
        }

        $opDeviceRowsQuery = TransferOperation::query()
            ->join('applications', 'applications.id', '=', 'transfer_operations.id_application')
            ->whereIn('transfer_operations.id_supply', $supplyIds)
            ->whereIn('transfer_operations.operation', self::CONSUMPTION_OPS)
            ->whereBetween('transfer_operations.created_at', [$historyFrom, $historyTo])
            ->whereNotNull('applications.id_devices');

        if (! empty($filters['device_id'])) {
            $opDeviceRowsQuery->where('applications.id_devices', (int) $filters['device_id']);
        } elseif (! empty($filters['cabinet_id'])) {
            $cabinetId = (int) $filters['cabinet_id'];
            $opDeviceRowsQuery->whereIn('applications.id_devices', function ($query) use ($cabinetId) {
                $query->select('id')
                    ->from('devices')
                    ->where('id_cabinet', $cabinetId);
            });
        }

        $opDeviceRows = $opDeviceRowsQuery
            ->select(['transfer_operations.id_supply', 'applications.id_devices'])
            ->distinct()
            ->get();

        $opDeviceIds = $opDeviceRows->pluck('id_devices')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $opDevices = Device::query()
            ->with(['hardwareModel.maker', 'cabinet'])
            ->whereIn('id', $opDeviceIds)
            ->get()
            ->keyBy('id');

        foreach ($opDeviceRows as $row) {
            $sid = (int) $row->id_supply;
            $did = (int) $row->id_devices;
            $device = $opDevices->get($did);
            if (! $device) {
                continue;
            }
            $payload = $this->devicePayload($device);
            $map[$sid][$payload['id']] = $payload;
        }

        return array_map(fn (array $devicesById) => array_values($devicesById), $map);
    }

    private function supplyModelLabel(Supply $supply): string
    {
        return $supply->hardwareModel?->name ?? '—';
    }

    private function supplyTypeLabel(Supply $supply): string
    {
        return $supply->hardwareModel?->type?->name ?? '—';
    }

    private function supplySelectLabel(Supply $supply): string
    {
        return $this->supplyModelLabel($supply).' (#'.$supply->id.')';
    }

    /**
     * @return array<string, mixed>
     */
    private function devicePayload(Device $device): array
    {
        $cabinet = $device->cabinet?->name ?? '—';
        $maker = $device->hardwareModel?->maker?->name;
        $model = $device->hardwareModel?->name ?? '—';
        $modelLabel = trim(($maker ? $maker.' ' : '').$model);
        $label = 'инв. '.($device->inv ?? '—').', '.$modelLabel.' ('.($device->ip ?? '—').') — '.$cabinet;

        return [
            'id' => (int) $device->id,
            'label' => $label,
            'inv' => (string) ($device->inv ?? ''),
            'ip' => (string) ($device->ip ?? ''),
            'model' => $modelLabel,
            'cabinet' => $cabinet,
            'search_blob' => mb_strtolower($label.' '.($device->inv ?? '').' '.($device->ip ?? '').' '.$modelLabel),
        ];
    }

    /**
     * @param  Collection<int, Device>  $devices
     * @return list<array<string, mixed>>
     */
    private function devicesPayload(Collection $devices): array
    {
        return $devices->map(fn (Device $device) => $this->devicePayload($device))->values()->all();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    private function sortRows(array $rows, array $filters): array
    {
        $sort = (string) ($filters['sort'] ?? 'projected_balance');
        $dir = strtolower((string) ($filters['dir'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $allowed = ['type', 'current_balance', 'avg_monthly', 'forecast_consumption', 'projected_balance', 'coverage_months'];
        if (! in_array($sort, $allowed, true)) {
            $sort = 'projected_balance';
        }
        $mult = $dir === 'desc' ? -1 : 1;

        usort($rows, function (array $a, array $b) use ($sort, $mult): int {
            if ($sort === 'type') {
                return $mult * strcasecmp(
                    (string) ($a['supply_type'] ?? ''),
                    (string) ($b['supply_type'] ?? '')
                );
            }

            $va = $a[$sort] ?? null;
            $vb = $b[$sort] ?? null;
            if ($va === null && $vb === null) {
                return 0;
            }
            if ($va === null) {
                return 1;
            }
            if ($vb === null) {
                return -1;
            }

            return $mult * ($va <=> $vb);
        });

        return $rows;
    }

    private function riskLevel(float $projectedBalance, float $avgMonthly): string
    {
        if ($projectedBalance <= 0) {
            return 'critical';
        }
        if ($avgMonthly > 0 && $projectedBalance <= $avgMonthly) {
            return 'warning';
        }

        return 'normal';
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function summary(array $rows, float $historyMonths, int $forecastMonths): array
    {
        $critical = 0;
        $warning = 0;
        foreach ($rows as $row) {
            if ($row['risk_level'] === 'critical') {
                $critical++;
            } elseif ($row['risk_level'] === 'warning') {
                $warning++;
            }
        }

        return [
            'positions_total' => count($rows),
            'critical_total' => $critical,
            'warning_total' => $warning,
            'normal_total' => max(0, count($rows) - $critical - $warning),
            'history_months' => round($historyMonths, 1),
            'forecast_months' => $forecastMonths,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>|null
     */
    private function forecastChart(array $rows, array $filters, int $forecastMonths): ?array
    {
        if ($rows === []) {
            return null;
        }

        $chartSupplyId = ! empty($filters['chart_supply_id'])
            ? (int) $filters['chart_supply_id']
            : (! empty($filters['supply_id']) ? (int) $filters['supply_id'] : null);

        $row = null;
        if ($chartSupplyId !== null) {
            foreach ($rows as $candidate) {
                if ((int) $candidate['supply_id'] === $chartSupplyId) {
                    $row = $candidate;
                    break;
                }
            }
        }
        if ($row === null) {
            $row = $rows[0];
        }

        $currentBalance = (float) $row['current_balance'];
        $avgMonthly = (float) $row['avg_monthly'];

        $labels = ['Сейчас'];
        $balanceData = [$currentBalance];
        $consumptionData = [0];

        for ($month = 1; $month <= $forecastMonths; $month++) {
            $labels[] = $month === 1 ? '1 мес.' : "{$month} мес.";
            $balanceData[] = round($currentBalance - ($avgMonthly * $month), 2);
            $consumptionData[] = round($avgMonthly, 2);
        }

        return [
            'supply_id' => (int) $row['supply_id'],
            'supply_label' => $row['supply_label'],
            'title' => 'Прогноз: '.$row['supply_label'],
            'current_balance' => $currentBalance,
            'avg_monthly' => $avgMonthly,
            'forecast_consumption' => (float) $row['forecast_consumption'],
            'projected_balance' => (float) $row['projected_balance'],
            'labels' => $labels,
            'datasets' => [
                [
                    'type' => 'line',
                    'label' => 'Остаток',
                    'data' => $balanceData,
                    'borderColor' => '#2b6cb0',
                    'backgroundColor' => 'rgba(43, 108, 176, 0.12)',
                    'fill' => true,
                    'tension' => 0.15,
                    'order' => 1,
                ],
                [
                    'type' => 'bar',
                    'label' => 'Расход за месяц',
                    'data' => $consumptionData,
                    'backgroundColor' => 'rgba(47, 133, 90, 0.55)',
                    'order' => 2,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptySummary(float $historyMonths, int $forecastMonths): array
    {
        return [
            'positions_total' => 0,
            'critical_total' => 0,
            'warning_total' => 0,
            'normal_total' => 0,
            'history_months' => round($historyMonths, 1),
            'forecast_months' => $forecastMonths,
        ];
    }

}
