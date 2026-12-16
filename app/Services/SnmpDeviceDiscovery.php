<?php

namespace App\Services;

use RuntimeException;

class SnmpDeviceDiscovery
{
    /**
     * Стандартные OID для получения информации об устройстве.
     * sysDescr — описание системы (часто содержит модель и производителя).
     */
    private const OID_SYSDESCR = '1.3.6.1.2.1.1.1.0';

    /** sysName — сетевое имя устройства */
    private const OID_SYSNAME = '1.3.6.1.2.1.1.5.0';

    /** hrDeviceDescr — описание устройства (принтеры, Host Resources MIB) */
    private const OID_HR_DEVICE_DESCR = '1.3.6.1.2.1.25.3.2.1.3.1';

    /** prtGeneralPrinterName (принтеры, RFC 3805) */
    private const OID_PRT_GENERAL_NAME = '1.3.6.1.2.1.43.5.1.1.17.1';

    public function __construct(
        private string $community = 'public',
        private int $timeoutMs = 2000,
        private int $retries = 2
    ) {}

    /**
     * Определяет модель и данные устройства по SNMP (IPv4/IPv6 или hostname).
     *
     * @return array{model: string|null, sysDescr: string|null, sysName: string|null, raw: array}
     */
    public function discover(string $host): array
    {
        $this->ensureSnmpExtensionLoaded();

        $host = trim($host);
        if ($host === '') {
            throw new RuntimeException('Не указан адрес устройства (host/IP).');
        }

        $timeout = (int) ceil($this->timeoutMs * 1000); // в микросекундах для snmp2_get

        $result = [
            'model' => null,
            'sysDescr' => null,
            'sysName' => null,
            'raw' => [],
        ];

        $oids = [
            'sysDescr' => self::OID_SYSDESCR,
            'sysName' => self::OID_SYSNAME,
            'hrDeviceDescr' => self::OID_HR_DEVICE_DESCR,
            'prtGeneralName' => self::OID_PRT_GENERAL_NAME,
        ];

        foreach ($oids as $key => $oid) {
            $value = $this->snmpGet($host, $oid, $timeout);
            if ($value !== null && $value !== '') {
                $result['raw'][$key] = $value;
            }
        }

        $result['sysDescr'] = $result['raw']['sysDescr'] ?? null;
        $result['sysName'] = $result['raw']['sysName'] ?? null;

        // Модель: приоритет hrDeviceDescr/prtGeneralName для принтеров, иначе sysDescr
        $result['model'] = $this->extractModel($result['raw']);

        return $result;
    }

    /**
     * Только получить sysDescr (удобно для быстрой проверки доступности и модели).
     */
    public function getSysDescr(string $host): ?string
    {
        $this->ensureSnmpExtensionLoaded();
        $timeout = (int) ceil($this->timeoutMs * 1000);
        return $this->snmpGet($host, self::OID_SYSDESCR, $timeout);
    }

    /**
     * Извлечь строку модели из сырых SNMP-значений.
     */
    private function extractModel(array $raw): ?string
    {
        $candidates = [
            $raw['hrDeviceDescr'] ?? null,
            $raw['prtGeneralName'] ?? null,
            $raw['sysDescr'] ?? null,
        ];

        foreach ($candidates as $s) {
            $s = $this->normalizeString($s);
            if ($s !== null && $s !== '') {
                return $s;
            }
        }

        return null;
    }

    private function snmpGet(string $host, string $oid, int $timeout): ?string
    {
        try {
            $value = @snmp2_get($host, $this->community, $oid, $timeout, $this->retries);
            if ($value === false) {
                return null;
            }
            return $this->normalizeString($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function normalizeString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        $s = trim((string) $value);
        // Убрать префикс типа "STRING: " из вывода snmp2_get
        if (preg_match('/^STRING:\s*["\']?(.*?)["\']?\s*$/is', $s, $m)) {
            $s = trim($m[1]);
        }
        return $s === '' ? null : $s;
    }

    private function ensureSnmpExtensionLoaded(): void
    {
        if (! extension_loaded('snmp')) {
            throw new RuntimeException(
                'Расширение PHP SNMP не установлено. Установите пакет php-snmp (Linux) или включите extension=snmp в php.ini.'
            );
        }
    }

    public function setCommunity(string $community): self
    {
        $this->community = $community;
        return $this;
    }

    public function setTimeout(int $timeoutMs): self
    {
        $this->timeoutMs = max(500, $timeoutMs);
        return $this;
    }

    public function setRetries(int $retries): self
    {
        $this->retries = max(0, $retries);
        return $this;
    }
}
