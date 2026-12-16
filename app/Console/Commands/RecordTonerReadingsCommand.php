<?php

namespace App\Console\Commands;

use App\Models\Device;
use App\Models\TonerReading;
use App\Services\Mon\BrotherTonerService;
use App\Services\Mon\CanonSnmpTonerService;
use App\Services\Mon\HpDesignJetInkService;
use App\Services\Mon\XeroxSnmpTonerService;
use Illuminate\Console\Command;

class RecordTonerReadingsCommand extends Command
{
    protected $signature = 'analytics:collect-toner';

    protected $description = 'Массовый опрос SNMP/HTML по всем устройствам учёта и сохранение снимков в аналитику (дублирует логику мониторинга для полного среза без UI)';

    public function handle(
        BrotherTonerService $brotherToner,
        XeroxSnmpTonerService $xeroxToner,
        CanonSnmpTonerService $canonToner,
        HpDesignJetInkService $hpDesignJetInk
    ): int {
        @set_time_limit(0);
        @ini_set('max_execution_time', '0');

        $community = env('MONITORING_SNMP_COMMUNITY', 'public');
        $xeroxToner->setCommunity($community)->setTimeout(1000)->setRetries(0);
        $canonToner->setCommunity($community)->setTimeout(1000)->setRetries(0);
        $hpDesignJetInk->setCommunity($community)->setTimeout(1000)->setRetries(0);
        $brotherToner->setTimeout(5);

        $devices = Device::query()
            ->with(['hardwareModel.maker'])
            ->notArchived()
            ->withFilledIp()
            ->get();

        $saved = 0;

        foreach ($devices as $device) {
            $ip = trim((string) $device->ip);
            if ($ip === '') {
                continue;
            }

            $maker = mb_strtolower($device->hardwareModel?->maker?->name ?? '');
            $name = mb_strtolower($device->hardwareModel?->name ?? '');
            $haystack = $maker.' '.$name;
            $modelLabel = trim(
                ($device->hardwareModel?->maker?->name ? $device->hardwareModel->maker->name.' ' : '').
                ($device->hardwareModel?->name ?? '')
            ) ?: '—';

            try {
                if (str_contains($haystack, 'xerox')) {
                    $data = $xeroxToner->getLevels($ip, $modelLabel);
                    $pagesPrinted = isset($data['pages_printed']) ? (int) $data['pages_printed'] : null;
                    TonerReading::query()->create([
                        'device_id' => $device->id,
                        'ip' => $ip,
                        'model_label' => $modelLabel,
                        'summary' => $data['summary'],
                        'pages_printed' => $pagesPrinted > 0 ? $pagesPrinted : null,
                        'levels' => [
                            'toner' => $data['toner'],
                            'drum' => $data['drum'],
                            'pages_printed' => $pagesPrinted > 0 ? $pagesPrinted : null,
                        ],
                    ]);
                    $saved++;
                } elseif (CanonSnmpTonerService::isSupportedHaystack($haystack)) {
                    $data = $canonToner->getLevels($ip, $modelLabel);
                    $pagesPrinted = isset($data['pages_printed']) ? (int) $data['pages_printed'] : null;
                    TonerReading::query()->create([
                        'device_id' => $device->id,
                        'ip' => $ip,
                        'model_label' => $modelLabel,
                        'summary' => $data['summary'],
                        'pages_printed' => $pagesPrinted > 0 ? $pagesPrinted : null,
                        'levels' => [
                            'toner' => $data['toner'],
                            'drum' => $data['drum'],
                            'pages_printed' => $pagesPrinted > 0 ? $pagesPrinted : null,
                        ],
                    ]);
                    $saved++;
                } elseif (HpDesignJetInkService::isSupportedHaystack($haystack)) {
                    $hpDesignJetInk->setCredentials(
                        (string) ($device->login ?? ''),
                        (string) ($device->password ?? '')
                    );
                    $data = $hpDesignJetInk->getLevels($ip, $modelLabel);
                    $pagesPrinted = isset($data['pages_printed']) ? (int) $data['pages_printed'] : null;
                    TonerReading::query()->create([
                        'device_id' => $device->id,
                        'ip' => $ip,
                        'model_label' => $modelLabel,
                        'summary' => $data['summary'],
                        'pages_printed' => $pagesPrinted > 0 ? $pagesPrinted : null,
                        'levels' => [
                            'toner' => $data['toner'],
                            'drum' => $data['drum'],
                            'pages_printed' => $pagesPrinted > 0 ? $pagesPrinted : null,
                        ],
                    ]);
                    $saved++;
                } elseif (str_contains($haystack, 'brother')) {
                    $brotherToner->setCredentials(
                        (string) ($device->login ?? ''),
                        (string) ($device->password ?? '')
                    );
                    $result = $brotherToner->getToner($ip, $community);
                    $summary = $result['toner'] ?? '—';
                    $pagesPrinted = isset($result['pages_printed']) ? (int) $result['pages_printed'] : null;
                    TonerReading::query()->create([
                        'device_id' => $device->id,
                        'ip' => $ip,
                        'model_label' => $modelLabel,
                        'summary' => is_string($summary) ? $summary : json_encode($summary),
                        'pages_printed' => $pagesPrinted > 0 ? $pagesPrinted : null,
                        'levels' => [
                            'toner' => $result['toner'],
                            'error' => $result['error'],
                            'pages_printed' => $pagesPrinted > 0 ? $pagesPrinted : null,
                        ],
                    ]);
                    $saved++;
                }
            } catch (\Throwable $e) {
                logger()->warning('analytics:collect-toner', [
                    'device_id' => $device->id,
                    'ip' => $ip,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Сохранено снимков тонера: {$saved}.");

        return self::SUCCESS;
    }
}
