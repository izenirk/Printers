<?php

namespace App\Services;

use RuntimeException;

/**
 * Получение алертов/ошибок принтера по SNMP (Printer MIB RFC 3805, prtAlertTable).
 * prtAlertTable: 1.3.6.1.2.1.43.16.1.1.1
 * .2 = prtAlertCode, .3 = prtAlertSeverityLevel, .4 = prtAlertDescription
 */
class SnmpDeviceAlerts
{
    /** prtAlertCode — код алерта */
    private const OID_PRT_ALERT_CODE = '1.3.6.1.2.1.43.16.1.1.1.2';

    /** prtAlertSeverityLevel — уровень серьёзности (critical, nonCritical, informational) */
    private const OID_PRT_ALERT_SEVERITY = '1.3.6.1.2.1.43.16.1.1.1.3';

    /** prtAlertDescription — текстовое описание */
    private const OID_PRT_ALERT_DESCRIPTION = '1.3.6.1.2.1.43.16.1.1.1.4';

    public function __construct(
        private string $community = 'public',
        private int $timeoutMs = 2000,
        private int $retries = 2
    ) {}

    /**
     * Получить список активных алертов/ошибок устройства по SNMP.
     *
     * @return array<int, array{code: int|string, description: string, severity: string}>
     */
    public function getAlerts(string $host): array
    {
        $this->ensureSnmpExtensionLoaded();

        $host = trim($host);
        if ($host === '') {
            return [];
        }

        $timeoutUs = (int) ($this->timeoutMs * 1000);

        $codes = $this->snmpWalk($host, self::OID_PRT_ALERT_CODE, $timeoutUs);
        $descriptions = $this->snmpWalk($host, self::OID_PRT_ALERT_DESCRIPTION, $timeoutUs);
        $severities = $this->snmpWalk($host, self::OID_PRT_ALERT_SEVERITY, $timeoutUs);

        if (empty($codes) && empty($descriptions)) {
            return [];
        }

        $alerts = [];
        $indexes = array_unique(array_merge(array_keys($codes), array_keys($descriptions)));

        foreach ($indexes as $idx) {
            $codeRaw = $codes[$idx] ?? null;
            $desc = $descriptions[$idx] ?? '';
            $severity = $severities[$idx] ?? '';

            $code = $this->snmpInt($codeRaw);
            if ($code === null && $codeRaw !== null) {
                $code = trim((string) $codeRaw);
            }
            $desc = $this->normalizeString($desc);
            $severity = $this->normalizeString($severity);

            // Пропускаем пустые или чисто информационные без кода
            if ($code !== null || $desc !== '') {
                $alerts[] = [
                    'code' => $code ?? '—',
                    'description' => $desc !== '' ? $desc : ('Код '.($code ?? '—')),
                    'severity' => $severity,
                ];
            }
        }

        return $alerts;
    }

    /**
     * Walk по OID, возвращает массив [индекс => значение].
     */
    private function snmpWalk(string $host, string $oid, int $timeoutUs): array
    {
        try {
            $result = @snmp2_walk($host, $this->community, $oid, $timeoutUs, $this->retries);
            if ($result === false || ! is_array($result)) {
                return [];
            }

            $out = [];
            $prefix = $oid.'.';
            foreach ($result as $fullOid => $value) {
                if (str_starts_with((string) $fullOid, $prefix)) {
                    $index = substr((string) $fullOid, strlen($prefix));
                    $out[$index] = $value;
                } elseif ($fullOid === $oid || str_starts_with((string) $fullOid, $oid)) {
                    $out['0'] = $value;
                }
            }

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    private function snmpInt(mixed $value): ?int
    {
        if ($value === false || $value === null || $value === '') {
            return null;
        }
        $s = preg_replace('/[^0-9\-]/', '', (string) $value);

        return $s === '' ? null : (int) $s;
    }

    private function normalizeString(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $s = trim((string) $value);
        if (preg_match('/^STRING:\s*["\']?(.*?)["\']?\s*$/is', $s, $m)) {
            $s = trim($m[1]);
        }

        return $s;
    }

    private function ensureSnmpExtensionLoaded(): void
    {
        if (! extension_loaded('snmp')) {
            throw new RuntimeException('Расширение PHP SNMP не установлено.');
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

    public function getTimeoutMs(): int
    {
        return $this->timeoutMs;
    }
}
