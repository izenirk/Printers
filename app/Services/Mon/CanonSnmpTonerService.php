<?php

namespace App\Services\Mon;

use App\Services\Mon\Concerns\ReadsSnmpPrintedPageCount;
use App\Services\Mon\Concerns\SupportsSnmpTonerQuery;
use RuntimeException;

/**
 * Уровень тонера/барабана Canon i-SENSYS по SNMP v1 (Printer MIB 1.3.6.1.2.1.43.11.1.1).
 * На MF440 series v2c не отвечает — только snmpget/snmpwalk (v1).
 */
class CanonSnmpTonerService
{
    use ReadsSnmpPrintedPageCount;
    use SupportsSnmpTonerQuery;

    private const OID_BASE = '1.3.6.1.2.1.43.11.1.1';

    private const OID_PRT_MARKER_LIFE_COUNT = '1.3.6.1.2.1.43.10.2.1.4';

    private const OID_SUPPLIES_DESCRIPTION = '1.3.6.1.2.1.43.11.1.1.6.1';

    /** prtMarkerSuppliesLevel — уровень (процент или код -2 unknown, -3 low). */
    private const OID_SUPPLIES_LEVEL = '1.3.6.1.2.1.43.11.1.1.9.1';

    public function __construct(
        string $community = 'public',
        int $timeoutMs = 1200,
        int $retries = 1
    ) {
        $this->community = $community;
        $this->timeoutMs = $timeoutMs;
        $this->retries = $retries;
    }

    public static function isSupportedModel(string $model): bool
    {
        $m = mb_strtolower(trim($model));
        if (! str_contains($m, 'canon')) {
            return false;
        }

        return str_contains($m, 'i-sensys')
            || str_contains($m, 'i sensys')
            || str_contains($m, 'mf443')
            || str_contains($m, 'mf44');
    }

    public static function isSupportedHaystack(string $makerAndModel): bool
    {
        return self::isSupportedModel($makerAndModel);
    }

    /**
     * @return array{
     *     toner: array<string, int|null>,
     *     drum: array<string, int|null>,
     *     summary: string,
     *     pages_printed: int|null,
     *     toner_level_available: bool,
     *     debug?: array<string, mixed>
     * }
     */
    public function getLevels(string $ip, string $model, bool $withDebug = false): array
    {
        $this->ensureSnmpExtensionLoaded();

        if (! self::isSupportedModel($model)) {
            throw new RuntimeException('Модель Canon не поддерживается. Для текущей реализации ожидается Canon i-SENSYS MF443dw.');
        }

        $debug = $withDebug ? ['snmp_version' => 'v1'] : [];

        [$tonerIndexes, $drumIndexes, $labels] = $this->resolveConsumableIndexes($ip);
        if ($withDebug) {
            $debug['toner_indexes'] = $tonerIndexes;
            $debug['drum_indexes'] = $drumIndexes;
            $debug['labels'] = $labels;
        }

        $toner = [];
        foreach ($tonerIndexes as $idx) {
            $toner['black'] = $withDebug
                ? $this->getPercent($ip, $idx, $debug)
                : $this->getPercent($ip, $idx);
            break;
        }

        $drum = [];
        foreach ($drumIndexes as $idx) {
            $drum['drum'] = $withDebug
                ? $this->getPercent($ip, $idx, $debug)
                : $this->getPercent($ip, $idx);
            break;
        }

        if ($toner === [] && $tonerIndexes === []) {
            $toner['black'] = $withDebug
                ? $this->getPercent($ip, '1.1', $debug)
                : $this->getPercent($ip, '1.1');
        }

        $hasPercent = false;
        foreach ([$toner, $drum] as $group) {
            foreach ($group as $value) {
                if ($value !== null && $value >= 0 && $value <= 100) {
                    $hasPercent = true;
                    break 2;
                }
            }
        }

        $supplyDetected = $tonerIndexes !== [] || $drumIndexes !== [] || ($labels !== []);
        $pagesPrinted = $withDebug
            ? $this->getPrintedPagesCountV1($ip, $debug)
            : $this->getPrintedPagesCountV1($ip);

        if (! $hasPercent && ! $supplyDetected && $pagesPrinted === null) {
            throw new RuntimeException('Нет ответа SNMP v1 от принтера Canon (проверьте community и доступ UDP/161).');
        }

        if (! $hasPercent && $supplyDetected) {
            if ($toner === []) {
                $toner['black'] = null;
            }
        }

        if (! $hasPercent && ! $supplyDetected) {
            throw new RuntimeException('Нет данных SNMP по расходникам Canon.');
        }

        $result = [
            'toner' => $toner,
            'drum' => $drum,
            'summary' => $this->formatSummary($toner, $drum),
            'pages_printed' => $pagesPrinted,
            'toner_level_available' => $hasPercent,
        ];

        if ($withDebug) {
            $result['debug'] = $debug;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>|null  $debug
     */
    protected function getPrintedPagesCountV1(string $ip, ?array &$debug = null): ?int
    {
        foreach (['1.1', '1', '1.1.1'] as $suffix) {
            $oid = self::OID_PRT_MARKER_LIFE_COUNT.".{$suffix}";
            $raw = $this->snmpGetV1($ip, $oid);
            if ($debug !== null) {
                $debug['pages_oid'][$suffix] = $raw;
            }
            $value = $this->snmpPageCountValue($raw);
            if ($this->isReasonablePageCount($value)) {
                return $value;
            }
        }

        $walk = $this->snmpWalkV1($ip, self::OID_PRT_MARKER_LIFE_COUNT);
        if (! is_array($walk)) {
            return null;
        }

        $candidates = [];
        foreach ($walk as $oid => $raw) {
            $value = $this->snmpPageCountValue($raw);
            if (! $this->isReasonablePageCount($value)) {
                continue;
            }
            if (is_string($oid) && preg_match('/\.4\.(?:1\.1|1)$/', $oid) === 1) {
                return $value;
            }
            $candidates[] = $value;
        }

        return $candidates === [] ? null : min($candidates);
    }

    /**
     * @return array{0: array<string>, 1: array<string>, 2: array<string, string>}
     */
    private function resolveConsumableIndexes(string $ip): array
    {
        if (! function_exists('snmpwalk')) {
            return [['1.1'], [], []];
        }

        $walk = $this->snmpWalkV1($ip, self::OID_SUPPLIES_DESCRIPTION);
        if (! is_array($walk)) {
            return [['1.1'], [], []];
        }

        $toner = [];
        $drum = [];
        $labels = [];

        foreach ($walk as $oid => $raw) {
            if (is_int($oid)) {
                $index = '1.'.((int) $oid + 1);
            } else {
                $index = $this->extractSupplyIndex($oid);
            }
            if ($index === null) {
                continue;
            }

            $label = mb_strtolower(trim($this->snmpStringValue($raw)));
            $labels[$index] = $this->snmpStringValue($raw);

            $isDrum = str_contains($label, 'drum') || str_contains($label, 'imaging');
            $isToner = str_contains($label, 'toner') || str_contains($label, 'cartridge');

            if ($isDrum) {
                $drum[] = $index;
                continue;
            }
            if ($isToner || ! str_contains($label, 'waste')) {
                $toner[] = $index;
            }
        }

        $toner = array_values(array_unique($toner));
        $drum = array_values(array_unique($drum));

        if ($toner === []) {
            $toner = ['1.1'];
        }

        return [$toner, $drum, $labels];
    }

    /**
     * Индекс расходника в Printer MIB: для MF440 часто «1.1» (маркер.расходник).
     */
    private function extractSupplyIndex(int|string $oid): ?string
    {
        $s = (string) $oid;

        if (preg_match('/\.6\.1\.(\d+)\.(\d+)$/', $s, $m) === 1) {
            return $m[1].'.'.$m[2];
        }

        if (preg_match('/\.6\.1\.(\d+)$/', $s, $m) === 1) {
            return $m[1];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $debug
     */
    private function getPercent(string $ip, string $index, ?array &$debug = null): ?int
    {
        $suffix = $this->supplyOidSuffix($index);
        $maxOid = self::OID_BASE.".8.{$suffix}";
        $levelOid = self::OID_BASE.".9.{$suffix}";

        $maxRaw = $this->snmpGetV1($ip, $maxOid);
        $levelRaw = $this->snmpGetV1($ip, $levelOid);

        if ($debug !== null) {
            $debug['oids'][$index] = [
                'max_oid' => $maxOid,
                'max_raw' => $maxRaw,
                'level_oid' => $levelOid,
                'level_raw' => $levelRaw,
            ];
        }

        $max = $this->snmpInt($maxRaw);
        $level = $this->snmpInt($levelRaw);

        if ($level !== null && $level >= 0 && $level <= 100) {
            if ($max > 0 && $max !== 100) {
                return (int) round(($level / $max) * 100);
            }

            return $level;
        }

        if ($max > 0 && $level !== null && $level >= 0) {
            return (int) round(($level / $max) * 100);
        }

        return null;
    }

    private function supplyOidSuffix(string $index): string
    {
        $index = trim($index);
        if (str_contains($index, '.')) {
            return $index;
        }

        return '1.'.$index;
    }

    /**
     * @param  array<string, int|null>  $toner
     * @param  array<string, int|null>  $drum
     */
    private function formatSummary(array $toner, array $drum): string
    {
        $parts = [];

        $black = $toner['black'] ?? null;
        if ($black !== null && $black >= 0 && $black <= 100) {
            $parts[] = 'K: '.$black.'%';
        } elseif ($toner !== []) {
            $parts[] = 'K: —';
        }

        $drumValue = $drum['drum'] ?? null;
        if ($drumValue !== null && $drumValue >= 0 && $drumValue <= 100) {
            $parts[] = 'Барабан: '.$drumValue.'%';
        }

        return $parts !== [] ? implode(' · ', $parts) : '—';
    }

    private function snmpInt(mixed $value): ?int
    {
        if ($value === false || $value === null) {
            return null;
        }
        $s = preg_replace('/[^0-9\-]/', '', (string) $value);

        return $s === '' ? null : (int) $s;
    }

    private function snmpV1TimeoutSeconds(): int
    {
        return max(1, (int) ceil($this->timeoutMs / 1000));
    }

    private function snmpGetV1(string $ip, string $oid): mixed
    {
        if (! function_exists('snmpget')) {
            return false;
        }

        return @snmpget(
            $ip,
            $this->community,
            $oid,
            $this->snmpV1TimeoutSeconds(),
            max(0, $this->retries)
        );
    }

    private function snmpWalkV1(string $ip, string $oid): mixed
    {
        $timeout = $this->snmpV1TimeoutSeconds();
        $retries = max(0, $this->retries);

        if (function_exists('snmprealwalk')) {
            return @snmprealwalk($ip, $this->community, $oid, $timeout, $retries);
        }

        if (! function_exists('snmpwalk')) {
            return false;
        }

        return @snmpwalk($ip, $this->community, $oid, $timeout, $retries);
    }

    private function snmpStringValue(mixed $raw): string
    {
        $s = trim((string) $raw);
        if (preg_match('/^STRING:\s*"(.*)"\s*$/s', $s, $m) === 1) {
            return $m[1];
        }

        return $s;
    }

    private function ensureSnmpExtensionLoaded(): void
    {
        if (! extension_loaded('snmp')) {
            throw new RuntimeException('Расширение PHP SNMP не установлено.');
        }
        if (! function_exists('snmpget') || ! function_exists('snmpwalk')) {
            throw new RuntimeException('Для Canon требуются функции SNMP v1 (snmpget/snmpwalk).');
        }
    }
}
