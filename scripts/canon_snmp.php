<?php

/**
 * SNMP v1-скрипт для Canon i-SENSYS MF443dw (тонер/барабан/счётчик страниц).
 * Логика дублируется в App\Services\Mon\CanonSnmpTonerService.
 *
 * Использование:
 *   php canon_snmp.php <ip> [community] [--json] [--debug]
 *
 * Примеры:
 *   php scripts/canon_snmp.php 10.100.2.181
 *   php scripts/canon_snmp.php 10.100.2.181 public --json
 *   php scripts/canon_snmp.php 10.100.2.181 public --debug
 */

use App\Services\Mon\CanonSnmpTonerService;

if ($argc < 2) {
    fwrite(STDERR, "Usage: php canon_snmp.php <ip> [community] [--json] [--debug]\n");
    exit(1);
}

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$ip = trim($argv[1]);
$community = 'public';
$asJson = false;
$debug = false;

foreach (array_slice($argv, 2) as $arg) {
    if ($arg === '--json') {
        $asJson = true;
    } elseif ($arg === '--debug') {
        $debug = true;
    } elseif (! str_starts_with($arg, '--')) {
        $community = $arg;
    }
}

$service = app(CanonSnmpTonerService::class);
$service->setCommunity($community)->setTimeout(3000)->setRetries(2);

try {
    $levels = $service->getLevels($ip, 'Canon i-SENSYS MF443dw', $debug);
} catch (Throwable $e) {
    if ($asJson || $debug) {
        echo json_encode([
            'ip' => $ip,
            'snmp_version' => 'v1',
            'error' => $e->getMessage(),
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT).PHP_EOL;
    } else {
        fwrite(STDERR, 'Ошибка: '.$e->getMessage().PHP_EOL);
    }

    exit(1);
}

$result = [
    'ip' => $ip,
    'snmp_version' => 'v1',
    'model' => 'Canon i-SENSYS MF443dw',
    'time' => date('c'),
    'toner' => $levels['toner'],
    'drum' => $levels['drum'],
    'summary' => $levels['summary'],
    'pages_printed' => $levels['pages_printed'],
    'toner_level_available' => $levels['toner_level_available'] ?? false,
];

if ($debug && isset($levels['debug'])) {
    $result['debug'] = $levels['debug'];
}

if ($asJson || $debug) {
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT).PHP_EOL;
    exit(0);
}

function bar(?int $percent, int $length = 20): string
{
    if ($percent === null) {
        return str_repeat('░', $length);
    }
    $filled = (int) round(($percent / 100) * $length);

    return str_repeat('█', $filled).str_repeat('░', $length - $filled);
}

echo PHP_EOL.'Canon i-SENSYS MF443dw — SNMP v1'.PHP_EOL;
echo str_repeat('─', 45).PHP_EOL;
echo "IP:              {$result['ip']}".PHP_EOL;
echo "Время:           {$result['time']}".PHP_EOL;
echo 'Страниц (SNMP):  '.($result['pages_printed'] !== null
    ? number_format($result['pages_printed'], 0, '', ' ').' стр.'
    : 'нет данных').PHP_EOL;
echo "Сводка:          {$result['summary']}".PHP_EOL;
echo 'Уровень тонера:   '.($result['toner_level_available'] ? 'доступен' : 'принтер не сообщает % (SNMP -2 unknown)').PHP_EOL.PHP_EOL;

foreach ($result['toner'] as $name => $percent) {
    echo 'Тонер ('.ucfirst($name).'):'.PHP_EOL;
    echo '   ['.bar($percent).'] '.($percent !== null ? "{$percent}%" : 'нет данных').PHP_EOL.PHP_EOL;
}
foreach ($result['drum'] as $name => $percent) {
    echo 'Барабан ('.ucfirst($name).'):'.PHP_EOL;
    echo '   ['.bar($percent).'] '.($percent !== null ? "{$percent}%" : 'нет данных').PHP_EOL.PHP_EOL;
}

echo str_repeat('─', 45).PHP_EOL;
