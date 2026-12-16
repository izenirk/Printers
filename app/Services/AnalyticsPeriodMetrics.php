<?php

namespace App\Services;

use App\Models\Device;
use App\Models\Supply;
use App\Models\TonerReading;
use App\Models\TransferOperation;
use App\Support\TransferOperationAnalytics;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/** Агрегаты аналитики за период: Δ страниц по устройствам и расход картриджей. */
class AnalyticsPeriodMetrics
{
    private const CARTRIDGE_OPS = ['at_work', 'written_off', 'disposed_of'];

    /**
     * @return list<array{
     *     device_id: int,
     *     device_label: string,
     *     device_inv: string,
     *     cabinet_id: int|null,
     *     cabinet_name: string,
     *     pages_start: int|null,
     *     pages_end: int|null,
     *     pages_delta: int|null,
     *     period_start_at: string|null,
     *     period_end_at: string|null
     * }>
     */
    public function pagesByDevice(?Carbon $dateFrom, ?Carbon $dateTo, ?int $deviceId, ?int $cabinetId): array
    {
        $base = $this->tonerReadingsBaseQuery($dateFrom, $dateTo, $deviceId, $cabinetId);

        $deviceIds = (clone $base)
            ->distinct()
            ->orderBy('device_id')
            ->pluck('device_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->values()
            ->all();

        if ($deviceIds === []) {
            return [];
        }

        $devices = Device::query()
            ->with(['hardwareModel', 'cabinet'])
            ->whereIn('id', $deviceIds)
            ->get()
            ->keyBy('id');

        $rows = [];
        foreach ($deviceIds as $did) {
            $scoped = $this->tonerReadingsBaseQuery($dateFrom, $dateTo, $did, $cabinetId);

            $readings = (clone $scoped)->orderBy('created_at')->orderBy('id')->get();
            if ($readings->isEmpty()) {
                continue;
            }

            $first = $readings->first();
            $last = $readings->last();

            $withPages = $readings->filter(fn (TonerReading $r) => $r->pages_printed_resolved !== null)->values();
            $firstWithPages = $withPages->first();
            $lastWithPages = $withPages->last();

            $pagesStart = $firstWithPages?->pages_printed_resolved;
            $pagesEnd = $lastWithPages?->pages_printed_resolved;
            $pagesDelta = null;
            if ($pagesStart !== null && $pagesEnd !== null && $pagesEnd >= $pagesStart) {
                $pagesDelta = $pagesEnd - $pagesStart;
            }

            $device = $devices->get($did);
            $rows[] = [
                'device_id' => $did,
                'device_label' => $device ? TransferOperationAnalytics::deviceLabelShort($device) : "устройство #{$did}",
                'device_inv' => $device ? (string) $device->inv : '',
                'cabinet_id' => $device?->id_cabinet,
                'cabinet_name' => $device ? TransferOperationAnalytics::cabinetName($device) : '—',
                'pages_start' => $pagesStart,
                'pages_end' => $pagesEnd,
                'pages_delta' => $pagesDelta,
                'period_start_at' => ($firstWithPages ?? $first)->created_at?->format('d.m.Y H:i'),
                'period_end_at' => ($lastWithPages ?? $last)->created_at?->format('d.m.Y H:i'),
            ];
        }

        usort($rows, function (array $a, array $b): int {
            $byCabinet = strcmp($a['cabinet_name'], $b['cabinet_name']);
            if ($byCabinet !== 0) {
                return $byCabinet;
            }

            return strcmp($a['device_inv'], $b['device_inv']);
        });

        return $rows;
    }

    /**
     * @return array{
     *     at_work: int,
     *     written_off: int,
     *     disposed_of: int,
     *     total: int
     * }
     */
    public function cartridgeTotals(?Carbon $dateFrom, ?Carbon $dateTo, ?int $deviceId, ?int $cabinetId): array
    {
        $totals = [
            'at_work' => 0,
            'written_off' => 0,
            'disposed_of' => 0,
            'total' => 0,
        ];

        foreach (self::CARTRIDGE_OPS as $op) {
            $sum = (int) $this->transferOperationsBaseQuery($dateFrom, $dateTo, $deviceId, $cabinetId)
                ->where('operation', $op)
                ->sum('quantity');
            $totals[$op] = $sum;
            $totals['total'] += $sum;
        }

        return $totals;
    }

    /**
     * @return list<array{
     *     id: int,
     *     id_supply: int,
     *     id_application: int|null,
     *     supply_label: string,
     *     date: string,
     *     application_label: string,
     *     at_work: int,
     *     written_off: int,
     *     disposed_of: int,
     *     total: int
     * }>
     */
    public function cartridgeBySupply(?Carbon $dateFrom, ?Carbon $dateTo, ?int $deviceId, ?int $cabinetId): array
    {
        $ops = $this->transferOperationsBaseQuery($dateFrom, $dateTo, $deviceId, $cabinetId)
            ->with(['supply.hardwareModel', 'application'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        if ($ops->isEmpty()) {
            return [];
        }

        $rows = [];
        foreach ($ops as $op) {
            $name = $op->supply?->hardwareModel?->name ?? '—';
            $qty = (int) $op->quantity;
            $operation = (string) $op->operation;

            $rows[] = [
                'id' => (int) $op->id,
                'id_supply' => (int) $op->id_supply,
                'id_application' => $op->id_application ? (int) $op->id_application : null,
                'supply_label' => $name.' (#'.$op->id_supply.')',
                'date' => $op->created_at?->format('d.m.Y') ?? '—',
                'application_label' => TransferOperationAnalytics::applicationReferenceOrDash($op),
                'at_work' => $operation === 'at_work' ? $qty : 0,
                'written_off' => $operation === 'written_off' ? $qty : 0,
                'disposed_of' => $operation === 'disposed_of' ? $qty : 0,
                'total' => $qty,
            ];
        }

        return $rows;
    }

    /**
     * @return Builder<TonerReading>
     */
    private function tonerReadingsBaseQuery(?Carbon $dateFrom, ?Carbon $dateTo, ?int $deviceId, ?int $cabinetId): Builder
    {
        $q = TonerReading::query()->whereNotNull('device_id');

        if ($dateFrom !== null) {
            $q->whereDate('created_at', '>=', $dateFrom->toDateString());
        }
        if ($dateTo !== null) {
            $q->whereDate('created_at', '<=', $dateTo->toDateString());
        }
        if ($deviceId !== null && $deviceId > 0) {
            $q->where('device_id', $deviceId);
        }
        if ($cabinetId !== null && $cabinetId > 0) {
            $q->whereHas('device', function (Builder $device) use ($cabinetId) {
                $device->where('id_cabinet', $cabinetId);
            });
        }

        return $q;
    }

    /**
     * @return Builder<TransferOperation>
     */
    private function transferOperationsBaseQuery(?Carbon $dateFrom, ?Carbon $dateTo, ?int $deviceId, ?int $cabinetId): Builder
    {
        $q = TransferOperation::query()->whereIn('operation', self::CARTRIDGE_OPS);

        if ($dateFrom !== null) {
            $q->whereDate('created_at', '>=', $dateFrom->toDateString());
        }
        if ($dateTo !== null) {
            $q->whereDate('created_at', '<=', $dateTo->toDateString());
        }

        if ($deviceId !== null && $deviceId > 0) {
            $device = Device::query()->find($deviceId);
            if ($device === null) {
                $q->whereRaw('0 = 1');

                return $q;
            }

            $supplyIds = $device->compatibleSupplies()
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $q->where(function (Builder $inner) use ($supplyIds, $deviceId) {
                if ($supplyIds !== []) {
                    $inner->whereIn('id_supply', $supplyIds);
                }
                $inner->orWhereHas('application', function (Builder $app) use ($deviceId) {
                    $app->where('id_devices', $deviceId);
                });
            });

            return $q;
        }

        if ($cabinetId !== null && $cabinetId > 0) {
            $deviceIds = Device::query()
                ->where('id_cabinet', $cabinetId)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            if ($deviceIds === []) {
                $q->whereRaw('0 = 1');

                return $q;
            }

            $supplyIds = $this->compatibleSupplyIdsForDevices($deviceIds);

            $q->where(function (Builder $inner) use ($supplyIds, $deviceIds) {
                if ($supplyIds !== []) {
                    $inner->whereIn('id_supply', $supplyIds);
                }
                $inner->orWhereHas('application', function (Builder $app) use ($deviceIds) {
                    $app->whereIn('id_devices', $deviceIds);
                });
            });
        }

        return $q;
    }

    /**
     * @param  list<int>  $deviceIds
     * @return list<int>
     */
    private function compatibleSupplyIdsForDevices(array $deviceIds): array
    {
        $ids = [];
        $devices = Device::query()->whereIn('id', $deviceIds)->get();
        foreach ($devices as $device) {
            foreach ($device->compatibleSupplies()->pluck('id') as $sid) {
                $ids[(int) $sid] = true;
            }
        }

        return array_keys($ids);
    }
}
