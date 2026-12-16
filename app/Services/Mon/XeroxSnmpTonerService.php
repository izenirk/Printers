<?php

namespace App\Services\Mon;

use App\Services\Mon\Concerns\ReadsSnmpPrintedPageCount;
use App\Services\Mon\Concerns\SupportsSnmpTonerQuery;
use RuntimeException;

/**
 * Уровень тонера/барабана Xerox по SNMP (Printer MIB 1.3.6.1.2.1.43.11.1.1).
 */
class XeroxSnmpTonerService
{
    use ReadsSnmpPrintedPageCount;
    use SupportsSnmpTonerQuery;

    private const OID_BASE = '1.3.6.1.2.1.43.11.1.1';

    /** @var array<string, array{label: string, toner: array<string, int>, drum: array<string, int>}> */
    private const DEVICES = [
        'xerox_3345' => [
            'label' => 'Xerox 3345',
            'toner' => ['black' => 1],
            'drum' => ['imaging_unit' => 2],
        ],
        'xerox_sc2020' => [
            'label' => 'Xerox SC2020 / DC2020',
            'toner' => [
                'cyan' => 1,
                'magenta' => 2,
                'yellow' => 3,
                'black' => 4,
            ],
            'drum' => ['drum' => 2],
        ],
        'xerox_default' => [
            'label' => 'Xerox',
            'toner' => ['black' => 1],
            'drum' => [],
        ],
    ];

    public function __construct(
        string $community = 'public',
        int $timeoutMs = 1200,
        int $retries = 1
    ) {
        $this->community = $community;
        $this->timeoutMs = $timeoutMs;
        $this->retries = $retries;
    }

    public static function detectDeviceType(string $model): ?string
    {
        $m = mb_strtolower(trim($model));
        if (! str_contains($m, 'xerox')) {
            return null;
        }
        if (str_contains($m, '3345')) {
            return 'xerox_3345';
        }
        if (preg_match('/\b(?:sc|dc)\s*2020\b|(?:sc|dc)2020/i', $m)) {
            return 'xerox_sc2020';
        }
        if (str_contains($m, 'docucentre') && str_contains($m, '2020')) {
            return 'xerox_sc2020';
        }

        return 'xerox_default';
    }

    /**
     * @return array{toner: array<string, int|null>, drum: array<string, int|null>, summary: string, pages_printed: int|null}
     */
    public function getLevels(string $ip, string $model): array
    {
        $this->ensureSnmpExtensionLoaded();

        $deviceType = self::detectDeviceType($model);
        if ($deviceType === null || ! isset(self::DEVICES[$deviceType])) {
            throw new RuntimeException('Модель Xerox не поддерживается. Добавьте конфигурацию в XeroxSnmpTonerService.');
        }

        $config = self::DEVICES[$deviceType];
        $toner = [];
        $drum = [];

        foreach ($config['toner'] as $name => $index) {
            $toner[$name] = $this->getPercent($ip, $index);
        }
        foreach ($config['drum'] as $name => $index) {
            $drum[$name] = $this->getPercent($ip, $index);
        }

        // Если по всем расходникам null, SNMP-данные не получены (чаще всего: нет сети/доступа).
        $hasAnyValue = false;
        foreach ($toner as $value) {
            if ($value !== null) {
                $hasAnyValue = true;
                break;
            }
        }
        if (! $hasAnyValue) {
            foreach ($drum as $value) {
                if ($value !== null) {
                    $hasAnyValue = true;
                    break;
                }
            }
        }
        if (! $hasAnyValue) {
            throw new RuntimeException('Нет сети');
        }

        return [
            'toner' => $toner,
            'drum' => $drum,
            'summary' => $this->formatSummary($toner, $drum),
            'pages_printed' => $this->getPrintedPagesCount($ip),
        ];
    }

    /**
     * @param  array<string, int|null>  $toner
     * @param  array<string, int|null>  $drum
     */
    private function formatSummary(array $toner, array $drum): string
    {
        $parts = [];
        $labels = ['black' => 'K', 'cyan' => 'C', 'magenta' => 'M', 'yellow' => 'Y'];
        foreach ($toner as $name => $p) {
            $l = $labels[$name] ?? ucfirst(mb_substr($name, 0, 1));
            $parts[] = $l.': '.($p !== null ? $p.'%' : '—');
        }
        $s = implode(' ', $parts);
        foreach ($drum as $name => $p) {
            if ($p !== null) {
                $s .= ' · Барабан: '.$p.'%';
                break;
            }
        }

        return $s ?: '—';
    }

    private function getPercent(string $ip, int $index): ?int
    {
        $base = self::OID_BASE;
        $timeoutUs = $this->timeoutMs * 1000;
        $maxRaw = @snmp2_get($ip, $this->community, "{$base}.8.1.{$index}", $timeoutUs, $this->retries);
        $currentRaw = @snmp2_get($ip, $this->community, "{$base}.9.1.{$index}", $timeoutUs, $this->retries);

        $max = $this->snmpInt($maxRaw);
        $current = $this->snmpInt($currentRaw);

        if ($max > 0 && $current !== null) {
            return (int) round(($current / $max) * 100);
        }

        return null;
    }

    private function snmpInt(mixed $value): ?int
    {
        if ($value === false || $value === null) {
            return null;
        }
        $s = preg_replace('/[^0-9\-]/', '', (string) $value);

        return $s === '' ? null : (int) $s;
    }

    private function ensureSnmpExtensionLoaded(): void
    {
        if (! extension_loaded('snmp')) {
            throw new RuntimeException('Расширение PHP SNMP не установлено.');
        }
    }
}
