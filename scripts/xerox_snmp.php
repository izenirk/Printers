<?php

/**
 * Универсальный SNMP-скрипт для Xerox (CLI-вывод).
 * Логика дублируется в App\Services\Mon\XeroxSnmpTonerService для раздела «Мониторинг».
 *
 * Использование:
 *   php xerox_snmp.php <ip> <device_type> [community]
 *
 * Примеры:
 *   php xerox_snmp.php 10.100.2.171 xerox_3345
 *   php xerox_snmp.php 10.100.2.171 xerox_sc2020 public
 */

if ($argc < 3) {
    echo "Usage: php xerox_snmp.php <ip> <device_type> [community]\n";
    echo "Device types: xerox_3345, xerox_sc2020\n";
    exit(1);
}

$ip        = $argv[1];
$type      = $argv[2];
$community = $argv[3] ?? 'public';

/**
 * Конфигурация моделей Xerox
 */
$devices = [
    'xerox_3345' => [
        'label' => 'Xerox 3345',
        'toner' => [
            'black' => 1,
        ],
        'drum' => [
            'imaging_unit' => 2,
        ],
    ],
    'xerox_sc2020' => [
        'label' => 'Xerox SC2020',
        'toner' => [
            'cyan'    => 1,
            'magenta' => 2,
            'yellow'  => 3,
            'black'   => 4,
        ],
        'drum' => [
            'drum' => 2,
        ],
    ],
];

if (!isset($devices[$type])) {
    echo "Unknown device type: {$type}\n";
    echo "Available types: " . implode(', ', array_keys($devices)) . "\n";
    exit(1);
}

function snmpInt($value)
{
    if ($value === false) {
        return null;
    }
    $s = trim((string) $value);
    if (preg_match('/:?\s*(\d+)\s*$/', $s, $m) === 1) {
        return (int) $m[1];
    }
    if (preg_match('/^\d+$/', $s) === 1) {
        return (int) $s;
    }

    return null;
}

function getPercent($ip, $community, $index)
{
    $base = '1.3.6.1.2.1.43.11.1.1';
    $maxRaw     = @snmp2_get($ip, $community, "{$base}.8.1.{$index}");
    $currentRaw = @snmp2_get($ip, $community, "{$base}.9.1.{$index}");
    $max     = snmpInt($maxRaw);
    $current = snmpInt($currentRaw);
    if ($max > 0 && $current !== null) {
        return (int) round(($current / $max) * 100);
    }
    return null;
}

/** Верхняя граница правдоподобного счётчика страниц. */
const MAX_REASONABLE_PAGE_COUNT = 1500000;

function isReasonablePageCount($value)
{
    return $value !== null && $value > 0 && $value <= MAX_REASONABLE_PAGE_COUNT;
}

/**
 * Счётчик напечатанных страниц (Printer MIB prtMarkerLifeCount, маркер 1).
 */
function getPrintedPages($ip, $community)
{
    $oidBase = '1.3.6.1.2.1.43.10.2.1.4';

    foreach (['1', '1.1'] as $suffix) {
        $raw = @snmp2_get($ip, $community, "{$oidBase}.{$suffix}");
        $value = snmpInt($raw);
        if (isReasonablePageCount($value)) {
            return $value;
        }
    }

    if (! function_exists('snmp2_walk')) {
        return null;
    }

    $walk = @snmp2_walk($ip, $community, $oidBase);
    if (! is_array($walk)) {
        return null;
    }

    $candidates = [];
    foreach ($walk as $oid => $raw) {
        $value = snmpInt($raw);
        if (! isReasonablePageCount($value)) {
            continue;
        }
        if (is_string($oid) && preg_match('/\.4\.(?:1\.1|1)$/', $oid) === 1) {
            return $value;
        }
        $candidates[] = $value;
    }

    return $candidates === [] ? null : min($candidates);
}

function bar($percent, $length = 20)
{
    if ($percent === null) {
        return str_repeat('░', $length);
    }
    $filled = (int) round(($percent / 100) * $length);
    return str_repeat('█', $filled) . str_repeat('░', $length - $filled);
}

$result = [
    'ip'             => $ip,
    'type'           => $type,
    'model'          => $devices[$type]['label'],
    'toner'          => [],
    'drum'           => [],
    'pages_printed'  => getPrintedPages($ip, $community),
    'time'           => date('c'),
];

foreach ($devices[$type]['toner'] as $name => $index) {
    $result['toner'][$name] = getPercent($ip, $community, $index);
}
foreach ($devices[$type]['drum'] as $name => $index) {
    $result['drum'][$name] = getPercent($ip, $community, $index);
}

echo PHP_EOL;
echo "🖨️  {$result['model']} — состояние принтера" . PHP_EOL;
echo str_repeat('─', 45) . PHP_EOL;
echo "📍 IP адрес:        {$result['ip']}" . PHP_EOL;
echo "🕒 Время проверки:  {$result['time']}" . PHP_EOL;
if ($result['pages_printed'] !== null) {
    echo "📄 Напечатано:      " . number_format($result['pages_printed'], 0, '', ' ') . ' стр.' . PHP_EOL;
} else {
    echo "📄 Напечатано:      нет данных" . PHP_EOL;
}
echo PHP_EOL;

foreach ($result['toner'] as $name => $percent) {
    echo "🖤 Тонер (" . ucfirst($name) . "):" . PHP_EOL;
    echo "   [" . bar($percent) . "] " . ($percent !== null ? "{$percent}%" : "нет данных") . PHP_EOL;
    if ($percent !== null && $percent <= 20) {
        echo "   ⚠️  Рекомендуется подготовить замену картриджа" . PHP_EOL;
    }
    echo PHP_EOL;
}

foreach ($result['drum'] as $name => $percent) {
    echo "🥁 Барабан (" . str_replace('_', ' ', ucfirst($name)) . "):" . PHP_EOL;
    echo "   [" . bar($percent) . "] " . ($percent !== null ? "{$percent}%" : "нет данных") . PHP_EOL;
    if ($percent !== null && $percent <= 15) {
        echo "   ⚠️  Рекомендуется замена барабана" . PHP_EOL;
    }
    echo PHP_EOL;
}

echo str_repeat('─', 45) . PHP_EOL;
