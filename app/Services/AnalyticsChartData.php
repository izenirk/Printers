<?php

namespace App\Services;

/**
 * Разбор уровней тонера из снимков аналитики (JSON из SNMP / сводка).
 *
 * @return array{C: ?int, M: ?int, Y: ?int, K: ?int}
 */
class AnalyticsChartData
{
    public static function parseTonerPercents(?array $levels, ?string $summary): array
    {
        $out = ['C' => null, 'M' => null, 'Y' => null, 'K' => null];

        if (is_array($levels)) {
            $toner = $levels['toner'] ?? null;
            if (is_array($toner)) {
                foreach (['cyan' => 'C', 'magenta' => 'M', 'yellow' => 'Y', 'black' => 'K'] as $key => $letter) {
                    if (array_key_exists($key, $toner) && $toner[$key] !== null && $toner[$key] !== '') {
                        $out[$letter] = (int) $toner[$key];
                    }
                }
            }
            if ($out['K'] === null && isset($toner) && is_string($toner)) {
                if (preg_match('/(\d+)/', $toner, $m)) {
                    $out['K'] = (int) $m[1];
                }
            }
            if ($out['K'] === null && isset($toner) && is_numeric($toner)) {
                $out['K'] = (int) round((float) $toner);
            }
        }

        if ($summary) {
            if (preg_match_all('/\b([CMYK]):\s*(\d+)/iu', $summary, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $out[strtoupper($match[1])] = (int) $match[2];
                }
            } elseif (preg_match('/\b(\d+)\s*%/', $summary, $m)) {
                $out['K'] = (int) $m[1];
            } elseif (preg_match('/^\s*(\d+)\s*%?\s*$/u', trim($summary), $m)) {
                $out['K'] = (int) $m[1];
            }
        }

        return $out;
    }
}
