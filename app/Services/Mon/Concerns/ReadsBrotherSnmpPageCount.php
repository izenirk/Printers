<?php

namespace App\Services\Mon\Concerns;

/**
 * Счётчик страниц Brother: brInfoCounter (1.3.6.1.4.1.2435.2.3.9.4.2.1.5.5.10) и запасной prtMarkerLifeCount.
 */
trait ReadsBrotherSnmpPageCount
{
    protected string $pageCountCommunity = 'public';

    protected int $pageCountTimeoutMs = 1200;

    protected int $pageCountRetries = 1;

    private const OID_BR_INFO_COUNTER = '1.3.6.1.4.1.2435.2.3.9.4.2.1.5.5.10';

    private const OID_PRT_MARKER_PAGE_COUNT = '1.3.6.1.2.1.43.10.2.1.4.1.1';

    /** Код сегмента «Page counter» в brInfoCounter. */
    private const BROTHER_PAGE_COUNTER_SEGMENT = '000104';

    protected function getBrotherPrintedPagesCount(string $ip): ?int
    {
        if (! extension_loaded('snmp')) {
            return null;
        }

        $community = $this->pageCountSnmpCommunity();
        $timeoutUs = $this->pageCountSnmpTimeoutMs() * 1000;
        $retries = $this->pageCountSnmpRetries();

        $fromBrotherOid = $this->fetchBrotherBrInfoCounter($ip, $community, $timeoutUs, $retries);
        if ($fromBrotherOid !== null) {
            return $fromBrotherOid;
        }

        $raw = @snmp2_get($ip, $community, self::OID_PRT_MARKER_PAGE_COUNT, $timeoutUs, $retries);

        return $this->snmpCounterInt($raw);
    }

    private function fetchBrotherBrInfoCounter(
        string $ip,
        string $community,
        int $timeoutUs,
        int $retries
    ): ?int {
        $raw = @snmp2_get($ip, $community, self::OID_BR_INFO_COUNTER, $timeoutUs, $retries);
        $bytes = $this->snmpValueToBytes($raw);
        if ($bytes === '') {
            return null;
        }

        return $this->parseBrotherBrInfoCounterBytes($bytes);
    }

    /**
     * Разбор бинарного brInfoCounter (сегмент 00 = Page counter, значение может быть разбито 0xFFFFFF).
     */
    public function parseBrotherBrInfoCounterBytes(string $bytes): ?int
    {
        $hex = strtolower(bin2hex($bytes));
        while (str_ends_with($hex, 'ffffffff')) {
            $hex = substr($hex, 0, -8);
        }

        $pos = strpos($hex, self::BROTHER_PAGE_COUNTER_SEGMENT);
        if ($pos === false) {
            return null;
        }

        $valueHex = substr($hex, $pos + strlen(self::BROTHER_PAGE_COUNTER_SEGMENT));
        $valueHex = str_replace('ffffff', '', $valueHex);
        if ($valueHex === '') {
            return null;
        }

        // Значение — до 4 байт (8 hex); при избытке берём последние 4 байта (как в brother library).
        if (strlen($valueHex) > 8) {
            $valueHex = substr($valueHex, -8);
        }

        $value = hexdec($valueHex);

        return $value > 0 ? (int) $value : null;
    }

    private function snmpValueToBytes(mixed $raw): string
    {
        if ($raw === false || $raw === null) {
            return '';
        }

        $s = (string) $raw;

        if (preg_match('/Hex-STRING:\s*(.*)$/is', $s, $m) === 1) {
            $out = '';
            foreach (preg_split('/\s+/', trim($m[1])) as $part) {
                if ($part === '') {
                    continue;
                }
                $out .= chr(hexdec($part));
            }

            return $out;
        }

        if (preg_match('/[^\x20-\x7E]/', $s) === 1) {
            return $s;
        }

        return '';
    }

    private function snmpCounterInt(mixed $raw): ?int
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

    protected function pageCountSnmpCommunity(): string
    {
        return $this->pageCountCommunity;
    }

    protected function pageCountSnmpTimeoutMs(): int
    {
        return $this->pageCountTimeoutMs;
    }

    protected function pageCountSnmpRetries(): int
    {
        return $this->pageCountRetries;
    }
}
