<?php

namespace App\Console\Commands;

use App\Jobs\FetchMonitoringTonerJob;
use App\Models\Device;
use App\Services\Mon\CanonSnmpTonerService;
use App\Services\Mon\HpDesignJetInkService;
use Illuminate\Console\Command;

class MonitoringTonerCommand extends Command
{
    protected $signature = 'monitoring:toner';

    protected $description = 'Поставить в очередь опрос тонера/чернил по учётным устройствам Brother, Xerox, Canon и HP DesignJet (таймаут одной задачи 20 с).';

    public function handle(): int
    {
        $community = env('MONITORING_SNMP_COMMUNITY', 'public');

        $devices = Device::query()
            ->with(['hardwareModel.maker'])
            ->notArchived()
            ->withFilledIp()
            ->get();

        if ($devices->isEmpty()) {
            $this->comment('Нет устройств с заполненным IP для автопроверки.');

            return self::SUCCESS;
        }

        $queued = 0;
        $skipped = 0;

        foreach ($devices as $device) {
            $ip = trim((string) $device->ip);
            if ($ip === '') {
                continue;
            }

            $maker = mb_strtolower($device->hardwareModel?->maker?->name ?? '');
            $name = mb_strtolower($device->hardwareModel?->name ?? '');
            $haystack = $maker.' '.$name;

            if (! str_contains($haystack, 'brother')
                && ! str_contains($haystack, 'xerox')
                && ! CanonSnmpTonerService::isSupportedHaystack($haystack)
                && ! HpDesignJetInkService::isSupportedHaystack($haystack)) {
                $skipped++;

                continue;
            }

            $modelLabel = trim(
                ($device->hardwareModel?->maker?->name ? $device->hardwareModel->maker->name.' ' : '').
                ($device->hardwareModel?->name ?? '')
            ) ?: '—';

            FetchMonitoringTonerJob::dispatch(
                (int) $device->id,
                $ip,
                $modelLabel,
                (string) ($device->login ?? ''),
                (string) ($device->password ?? ''),
                (string) $community
            );
            $queued++;
        }

        logger()->info('monitoring:toner-queued', [
            'queued' => $queued,
            'skipped' => $skipped,
        ]);

        $this->info("В очередь добавлено задач: {$queued}, пропущено (не Brother/Xerox/Canon/HP DesignJet): {$skipped}. Для скорости запустите несколько воркеров: queue:work --timeout=30");

        return self::SUCCESS;
    }
}
