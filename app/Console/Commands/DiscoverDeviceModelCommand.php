<?php

namespace App\Console\Commands;

use App\Services\SnmpDeviceDiscovery;
use Illuminate\Console\Command;

class DiscoverDeviceModelCommand extends Command
{
    protected $signature = 'device:discover-model
                            {host : IP-адрес или hostname устройства}
                            {--community=public : SNMP community string}
                            {--timeout=2000 : Таймаут в миллисекундах}';

    protected $description = 'Определить модель устройства по SNMP (sysDescr и при необходимости hrDeviceDescr)';

    public function handle(SnmpDeviceDiscovery $discovery): int
    {
        $host = $this->argument('host');
        $community = $this->option('community');
        $timeout = (int) $this->option('timeout');

        $discovery
            ->setCommunity($community)
            ->setTimeout($timeout);

        $this->info("Запрос к устройству: {$host} (community: {$community})");

        try {
            $result = $discovery->discover($host);
        } catch (\Throwable $e) {
            $this->error('Ошибка: ' . $e->getMessage());
            return self::FAILURE;
        }

        if ($result['model'] === null && $result['sysDescr'] === null && empty($result['raw'])) {
            $this->warn('Не удалось получить данные по SNMP. Проверьте IP, доступность устройства и community string.');
            return self::FAILURE;
        }

        $this->newLine();
        $this->line('Модель (определённая): ' . ($result['model'] ?? '(не удалось извлечь)'));
        if ($result['sysDescr'] !== null) {
            $this->line('sysDescr: ' . $result['sysDescr']);
        }
        if ($result['sysName'] !== null) {
            $this->line('sysName: ' . $result['sysName']);
        }

        if (! empty($result['raw'])) {
            $this->newLine();
            $this->line('Все полученные OID:');
            foreach ($result['raw'] as $key => $value) {
                $this->line("  {$key}: " . (is_string($value) ? $value : json_encode($value)));
            }
        }

        return self::SUCCESS;
    }
}
