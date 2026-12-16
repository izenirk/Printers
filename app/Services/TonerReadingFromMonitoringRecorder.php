<?php

namespace App\Services;

use App\Models\Device;
use App\Models\TonerReading;

/**
 * Сохраняет снимок тонера в аналитику из данных мониторинга (без повторного SNMP/HTTP).
 *
 * @phpstan-param array{toner?: string|null, error?: string|null, device_errors?: array<int, array<string, mixed>>, pages_printed?: int|null} $payload
 */
final class TonerReadingFromMonitoringRecorder
{
    public static function record(?Device $device, string $ip, string $modelLabel, array $payload): void
    {
        $ip = trim($ip);
        if ($ip === '') {
            return;
        }

        $toner = $payload['toner'] ?? null;
        $errRaw = $payload['error'] ?? null;
        $error = is_string($errRaw) ? trim($errRaw) : null;
        if ($error === '') {
            $error = null;
        }

        $summary = '—';
        if (is_string($toner)) {
            $t = trim($toner);
            if ($t !== '') {
                $summary = $t;
            }
        } elseif ($toner !== null) {
            $enc = json_encode($toner, JSON_UNESCAPED_UNICODE);

            $summary = $enc !== false && $enc !== '' ? $enc : '—';
        }
        if ($summary === '—' && $error !== null) {
            $summary = $error;
        }

        $pagesPrinted = $payload['pages_printed'] ?? null;
        $pagesPrinted = is_numeric($pagesPrinted) ? (int) $pagesPrinted : null;
        if ($pagesPrinted !== null && $pagesPrinted < 0) {
            $pagesPrinted = null;
        }

        TonerReading::query()->create([
            'device_id' => $device?->id,
            'ip' => $ip,
            'model_label' => trim($modelLabel) !== '' ? trim($modelLabel) : null,
            'summary' => $summary,
            'pages_printed' => $pagesPrinted,
            'levels' => [
                'toner' => $toner,
                'error' => $error,
                'device_errors' => $payload['device_errors'] ?? [],
                'pages_printed' => $pagesPrinted,
            ],
        ]);
    }
}
