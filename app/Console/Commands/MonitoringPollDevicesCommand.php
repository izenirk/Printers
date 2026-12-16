<?php

namespace App\Console\Commands;

use App\Models\Device;
use App\Services\SnmpDeviceDiscovery;
use Illuminate\Console\Command;

class MonitoringPollDevicesCommand extends Command
{
    protected $signature = 'monitoring:poll
                            {--community= : SNMP community (иначе MONITORING_SNMP_COMMUNITY или public)}';

    protected $description = 'Опрос по SNMP учётных устройств с заполненным IP (для планировщика, обычно каждые 10 мин).';

    public function handle(SnmpDeviceDiscovery $discovery): int
    {
        $community = $this->option('community') ?: env('MONITORING_SNMP_COMMUNITY', 'public');
        $discovery->setCommunity($community);

        $devices = Device::query()
            ->with(['hardwareModel.maker'])
            ->notArchived()
            ->withFilledIp()
            ->orderBy('inv')
            ->get();

        if ($devices->isEmpty()) {
            $this->comment('Нет устройств с IP для опроса.');

            return self::SUCCESS;
        }

        $ok = 0;
        $fail = 0;

        foreach ($devices as $device) {
            $ip = trim((string) $device->ip);
            if ($ip === '') {
                continue;
            }

            try {
                $result = $discovery->discover($ip);
                if ($result['model'] === null && $result['sysDescr'] === null && empty($result['raw'])) {
                    $fail++;
                    logger()->warning('monitoring:poll', ['ip' => $ip, 'inv' => $device->inv, 'status' => 'empty']);
                    if ($this->output->isVerbose()) {
                        $this->warn("{$ip} (инв. {$device->inv}): нет данных SNMP");
                    }
                } else {
                    $ok++;
                    $model = $result['model'] ?? $result['sysDescr'] ?? '—';
                    logger()->info('monitoring:poll', [
                        'ip' => $ip,
                        'inv' => $device->inv,
                        'snmp_model' => $model,
                    ]);
                    if ($this->output->isVerbose()) {
                        $this->line("{$ip} (инв. {$device->inv}): {$model}");
                    }
                }
            } catch (\Throwable $e) {
                $fail++;
                logger()->warning('monitoring:poll', ['ip' => $ip, 'inv' => $device->inv, 'error' => $e->getMessage()]);
                if ($this->output->isVerbose()) {
                    $this->warn("{$ip} (инв. {$device->inv}): {$e->getMessage()}");
                }
            }
        }

        $this->info("Опрос SNMP: всего {$devices->count()}, ответили {$ok}, ошибок или пустой ответ {$fail}.");

        return self::SUCCESS;
    }
}
