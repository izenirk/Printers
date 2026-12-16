<?php

/**
 * Опрос HP DesignJet (чернила + счётчик страниц). Логика в App\Services\Mon\HpDesignJetInkService.
 *
 *   php hp_designjet_poll.php <ip> [community] [--json]
 *
 * Пример:
 *   php scripts/hp_designjet_poll.php 10.100.5.50 public
 */

use App\Services\Mon\HpDesignJetInkService;

if ($argc < 2) {
    fwrite(STDERR, "Usage: php hp_designjet_poll.php <ip> [community] [--json]\n");
    exit(1);
}

require __DIR__.'/../vendor/autoload.php';
$app = require_once __DIR__.'/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$ip = trim($argv[1]);
$community = 'public';
$asJson = false;

foreach (array_slice($argv, 2) as $arg) {
    if ($arg === '--json') {
        $asJson = true;
    } elseif (! str_starts_with($arg, '--')) {
        $community = $arg;
    }
}

$service = app(HpDesignJetInkService::class);
$service->setCommunity($community)->setTimeout(1500)->setRetries(1);

try {
    $levels = $service->getLevels($ip, 'HP DesignJet');
} catch (Throwable $e) {
    if ($asJson) {
        echo json_encode([
            'ip' => $ip,
            'error' => $e->getMessage(),
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT).PHP_EOL;
    } else {
        fwrite(STDERR, 'Ошибка: '.$e->getMessage().PHP_EOL);
    }
    exit(1);
}

$result = [
    'ip' => $ip,
    'model' => 'HP DesignJet',
    'time' => date('c'),
    'ink' => $levels['toner'],
    'summary' => $levels['summary'],
    'pages_printed' => $levels['pages_printed'],
];

if ($asJson) {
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

echo PHP_EOL.'HP DesignJet — состояние'.PHP_EOL;
echo str_repeat('─', 45).PHP_EOL;
echo "IP:              {$result['ip']}".PHP_EOL;
echo "Время:           {$result['time']}".PHP_EOL;
echo 'Страниц (SNMP):  '.($result['pages_printed'] !== null
    ? number_format($result['pages_printed'], 0, '', ' ').' стр.'
    : 'нет данных').PHP_EOL;
echo "Сводка:          {$result['summary']}".PHP_EOL.PHP_EOL;

foreach ($result['ink'] as $name => $percent) {
    echo 'Чернила ('.ucfirst($name).'):'.PHP_EOL;
    echo '   ['.bar($percent).'] '.($percent !== null ? "{$percent}%" : 'нет данных').PHP_EOL;
    if ($percent !== null && $percent <= 20) {
        echo "   ⚠️  Рекомендуется подготовить замену картриджа".PHP_EOL;
    }
    echo PHP_EOL;
}

echo str_repeat('─', 45).PHP_EOL;
