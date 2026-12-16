<?php

namespace App\Services\Mon;

/**
 * Нормализация описаний SNMP-оповещений для мониторинга (напр. «нет бумаги»).
 */
final class SnmpAlertNormalizer
{
    /** @var list<string> */
    private const NO_PAPER_PATTERNS = [
        'out of paper', 'no paper', 'paper empty', 'paper tray empty',
        'load paper', 'add paper', 'insert paper', 'закончилась бумага', 'нет бумаги',
    ];

    /**
     * @param  array<int, array<string, mixed>>  $alerts
     * @return array<int, array{code: int|string, description: string, severity: string}>
     */
    public static function normalizeDescriptions(array $alerts): array
    {
        return array_map(function (array $a): array {
            $desc = (string) ($a['description'] ?? '');
            $descLower = mb_strtolower($desc);
            foreach (self::NO_PAPER_PATTERNS as $p) {
                if (str_contains($descLower, $p) && ! str_contains($descLower, 'jam')) {
                    $desc = 'Нет бумаги';
                    break;
                }
            }

            return [
                'code' => $a['code'] ?? '',
                'description' => $desc,
                'severity' => (string) ($a['severity'] ?? ''),
            ];
        }, $alerts);
    }
}
