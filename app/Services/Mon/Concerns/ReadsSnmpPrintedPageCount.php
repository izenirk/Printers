<?php

namespace App\Services\Mon\Concerns;

/**
 * Счётчик напечатанных страниц по Printer MIB (prtMarkerLifeCount, 1.3.6.1.2.1.43.10.2.1.4).
 */
trait ReadsSnmpPrintedPageCount
{
    private const OID_PRT_MARKER_LIFE_COUNT = '1.3.6.1.2.1.43.10.2.1.4';

    /** Верхняя граница правдоподобного счётчика для офисного МФУ. */
    private const MAX_REASONABLE_PAGE_COUNT = 1_500_000;

    protected string $pageCountCommunity = 'public';

    protected int $pageCountTimeoutMs = 1200;

    protected int $pageCountRetries = 1;

    protected function getPrintedPagesCount(string $ip): ?int
    {
        $community = $this->pageCountSnmpCommunity();
        $timeoutUs = $this->pageCountSnmpTimeoutMs() * 1000;
        $retries = $this->pageCountSnmpRetries();

        // На Xerox и большинстве устройств общий счётчик — маркер с индексом 1 (или 1.1).
        foreach (['1', '1.1'] as $suffix) {
            $raw = @snmp2_get(
                $ip,
                $community,
                self::OID_PRT_MARKER_LIFE_COUNT.".{$suffix}",
                $timeoutUs,
                $retries
            );
            $value = $this->snmpPageCountValue($raw);
            if ($this->isReasonablePageCount($value)) {
                return $value;
            }
        }

        return $this->pickBestMarkerLifeCountFromWalk($ip, $community, $timeoutUs, $retries);
    }

    /**
     * @return array<int, int>
     */
    private function collectReasonableMarkerLifeCounts(
        string $ip,
        string $community,
        int $timeoutUs,
        int $retries
    ): array {
        $counts = [];

        if (! function_exists('snmp2_walk')) {
            return $counts;
        }

        $walk = @snmp2_walk(
            $ip,
            $community,
            self::OID_PRT_MARKER_LIFE_COUNT,
            $timeoutUs,
            $retries
        );

        if (! is_array($walk)) {
            return $counts;
        }

        foreach ($walk as $oid => $raw) {
            $value = $this->snmpPageCountValue($raw);
            if (! $this->isReasonablePageCount($value)) {
                continue;
            }

            if (is_string($oid) && preg_match('/\.4\.(?:1\.1|1)$/', $oid) === 1) {
                return [$value];
            }

            $counts[] = $value;
        }

        return $counts;
    }

    private function pickBestMarkerLifeCountFromWalk(
        string $ip,
        string $community,
        int $timeoutUs,
        int $retries
    ): ?int {
        $counts = $this->collectReasonableMarkerLifeCounts($ip, $community, $timeoutUs, $retries);
        if ($counts === []) {
            return null;
        }

        // Не max(): среди маркеров иногда попадаются счётчики расходников с завышенными значениями.
        return min($counts);
    }

    protected function isReasonablePageCount(?int $value): bool
    {
        return $value !== null && $value > 0 && $value <= self::MAX_REASONABLE_PAGE_COUNT;
    }

    /**
     * Парсинг Counter32/Gauge32/INTEGER из ответа PHP SNMP (не склеивать цифры из типа).
     */
    protected function snmpPageCountValue(mixed $raw): ?int
    {
        if ($raw === false || $raw === null) {
            return null;
        }

        $s = trim((string) $raw);

        if (preg_match('/:?\s*(\d+)\s*$/', $s, $m) === 1) {
            return (int) $m[1];
        }

        if (preg_match('/^\d+$/', $s) === 1) {
            return (int) $s;
        }

        return null;
    }

    /**
     * Параметры из SupportsSnmpTonerQuery (Xerox) или локальные свойства трейта (Brother).
     */
    protected function pageCountSnmpCommunity(): string
    {
        if (property_exists($this, 'community') && is_string($this->community) && $this->community !== '') {
            return $this->community;
        }

        return $this->pageCountCommunity;
    }

    protected function pageCountSnmpTimeoutMs(): int
    {
        if (property_exists($this, 'timeoutMs')) {
            return max(500, (int) $this->timeoutMs);
        }

        return $this->pageCountTimeoutMs;
    }

    protected function pageCountSnmpRetries(): int
    {
        if (property_exists($this, 'retries')) {
            return max(0, min(5, (int) $this->retries));
        }

        return $this->pageCountRetries;
    }
}
