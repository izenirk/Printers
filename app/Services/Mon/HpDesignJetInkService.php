<?php

namespace App\Services\Mon;

use App\Services\Mon\Concerns\ParsesHpDesignJetInkXml;
use App\Services\Mon\Concerns\ReadsSnmpPrintedPageCount;
use App\Services\Mon\Concerns\SupportsSnmpTonerQuery;
use RuntimeException;

/**
 * Уровень чернил и счётчик печати HP DesignJet (HTTP XML + SNMP).
 */
class HpDesignJetInkService
{
    use ParsesHpDesignJetInkXml;
    use ReadsSnmpPrintedPageCount;
    use SupportsSnmpTonerQuery;

    protected string $httpUsername = '';

    protected string $httpPassword = '';

    /** Таймаут HTTP-запроса к EWS (секунды). */
    protected int $httpTimeoutSeconds = 6;

    private const OID_SUPPLY_BASE = '1.3.6.1.2.1.43.11.1.1';

    /** Enterprise HP: процент чернил, индекс слота (T630: 1–4 ≈ C,M,Y,K). */
    private const HP_INK_BASE = '1.3.6.1.4.1.11.2.3.9.4.2.1.4.1.5.4';

    /** @var array<int, string> */
    private const DEFAULT_INK_SLOTS = [
        1 => 'cyan',
        2 => 'magenta',
        3 => 'yellow',
        4 => 'black',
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

    public function setCredentials(string $username, string $password): static
    {
        $this->httpUsername = $username;
        $this->httpPassword = $password;

        return $this;
    }

    public function setHttpTimeout(int $seconds): static
    {
        $this->httpTimeoutSeconds = max(2, $seconds);

        return $this;
    }

    public static function isSupportedModel(string $model): bool
    {
        $m = mb_strtolower(trim($model));
        if ($m === '') {
            return false;
        }
        if (str_contains($m, 'designjet')) {
            return true;
        }

        return str_contains($m, 'hp') && preg_match('/\b(t\d{3}|page\s*wide)\b/i', $m) === 1;
    }

    public static function isSupportedHaystack(string $makerAndModel): bool
    {
        return self::isSupportedModel($makerAndModel);
    }

    /**
     * @return array{toner: array<string, int|null>, drum: array<string, int|null>, summary: string, pages_printed: int|null}
     */
    public function getLevels(string $ip, string $model): array
    {
        $ip = trim($ip);
        if ($ip === '') {
            throw new RuntimeException('Не указан IP устройства.');
        }

        if (! self::isSupportedModel($model)) {
            throw new RuntimeException('Модель HP DesignJet не распознана. Укажите DesignJet в названии модели.');
        }

        $ink = $this->fetchInkLevels($ip);
        $pagesPrinted = $this->getPrintedPagesCount($ip);

        $hasInk = false;
        foreach ($ink as $value) {
            if ($value !== null) {
                $hasInk = true;
                break;
            }
        }

        if (! $hasInk && $pagesPrinted === null) {
            throw new RuntimeException('Нет данных по чернилам и счётчику печати (проверьте SNMP, HTTPS/XML и доступ к принтеру).');
        }

        if (! $hasInk) {
            throw new RuntimeException('Нет данных по уровню чернил (проверьте HTTPS/XML и SNMP community).');
        }

        return [
            'toner' => $ink,
            'drum' => [],
            'summary' => $this->formatSummary($ink),
            'pages_printed' => $pagesPrinted,
        ];
    }

    /**
     * @return array<string, int|null>
     */
    private function fetchInkLevels(string $ip): array
    {
        $fromHttp = $this->fetchInkFromHttp($ip);
        if ($fromHttp !== []) {
            return $this->normalizeInkMap($fromHttp);
        }

        $fromSnmp = [];
        foreach (self::DEFAULT_INK_SLOTS as $slot => $name) {
            $fromSnmp[$name] = $this->hpInkPercentSnmp($ip, $slot);
        }

        $hasSnmp = false;
        foreach ($fromSnmp as $value) {
            if ($value !== null) {
                $hasSnmp = true;
                break;
            }
        }
        if ($hasSnmp) {
            return $fromSnmp;
        }

        return $this->normalizeInkMap($this->fetchInkFromPrinterMib($ip));
    }

    /**
     * @return array<string, int>
     */
    private function fetchInkFromHttp(string $ip): array
    {
        $paths = [
            "https://{$ip}/DevMgmt/ProductUsageDyn.xml",
            "https://{$ip}/DevMgmt/ConsumableConfigDyn.xml",
        ];

        $merged = [];
        foreach ($paths as $url) {
            $xml = $this->fetchHpDesignJetXml($url);
            if ($xml === null) {
                continue;
            }
            foreach ($this->parseInkLevelsFromHpXml($xml) as $color => $pct) {
                if (! isset($merged[$color])) {
                    $merged[$color] = $pct;
                }
            }
        }

        return $merged;
    }

    /**
     * @return array<string, int>
     */
    private function fetchInkFromPrinterMib(string $ip): array
    {
        $this->ensureSnmpExtensionLoaded();
        $out = [];
        for ($index = 1; $index <= 8; $index++) {
            $pct = $this->supplyPercentSnmp($ip, $index);
            if ($pct !== null) {
                $out["supply_{$index}"] = $pct;
            }
        }

        return $out;
    }

    private function hpInkPercentSnmp(string $ip, int $slot): ?int
    {
        $this->ensureSnmpExtensionLoaded();
        $timeoutUs = $this->timeoutMs * 1000;
        $raw = @snmp2_get($ip, $this->community, self::HP_INK_BASE.".{$slot}.1.0", $timeoutUs, $this->retries);
        $value = $this->snmpInt($raw);
        if ($value !== null && $value >= 0 && $value <= 100) {
            return $value;
        }

        return null;
    }

    private function supplyPercentSnmp(string $ip, int $index): ?int
    {
        $timeoutUs = $this->timeoutMs * 1000;
        $maxRaw = @snmp2_get($ip, $this->community, self::OID_SUPPLY_BASE.".8.1.{$index}", $timeoutUs, $this->retries);
        $currentRaw = @snmp2_get($ip, $this->community, self::OID_SUPPLY_BASE.".9.1.{$index}", $timeoutUs, $this->retries);
        $max = $this->snmpInt($maxRaw);
        $current = $this->snmpInt($currentRaw);
        if ($max > 0 && $current !== null) {
            return (int) round(($current / $max) * 100);
        }

        return null;
    }

    /**
     * @param  array<string, int|null>  $ink
     */
    private function formatSummary(array $ink): string
    {
        $order = ['black', 'cyan', 'magenta', 'yellow'];
        $labels = ['black' => 'K', 'cyan' => 'C', 'magenta' => 'M', 'yellow' => 'Y'];
        $parts = [];

        foreach ($order as $name) {
            if (! array_key_exists($name, $ink)) {
                continue;
            }
            $p = $ink[$name];
            $l = $labels[$name] ?? strtoupper(mb_substr($name, 0, 1));
            $parts[] = $l.': '.($p !== null ? $p.'%' : '—');
        }

        foreach ($ink as $name => $p) {
            if (in_array($name, $order, true)) {
                continue;
            }
            $parts[] = ucfirst($name).': '.($p !== null ? $p.'%' : '—');
        }

        return $parts !== [] ? implode(' ', $parts) : '—';
    }

    /**
     * @param  array<string, int>  $levels
     * @return array<string, int|null>
     */
    private function normalizeInkMap(array $levels): array
    {
        $out = [];
        foreach ($levels as $key => $pct) {
            $name = $this->normalizeHpInkColorKey((string) $key);
            if ($name === '') {
                $name = (string) $key;
            }
            $out[$name] = max(0, min(100, (int) $pct));
        }

        return $out;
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
