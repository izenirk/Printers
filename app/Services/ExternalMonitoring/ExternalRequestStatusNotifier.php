<?php

namespace App\Services\ExternalMonitoring;

use App\Models\Application;
use App\Support\ExternalRequestStatusCatalog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class ExternalRequestStatusNotifier
{
    public function sendInProgress(Application $application, string $performedByLogin): void
    {
        $canonical = ExternalRequestStatusCatalog::outboundInProgressPayload();
        $this->send($application, $canonical, null, $performedByLogin);
    }

    /**
     * Уведомление «работы завершены, ожидается приёмка на сервере заявок» (их current_status_id = 7, не 8).
     */
    public function sendCompleted(Application $application, ?string $comment, string $performedByLogin): void
    {
        $canonical = ExternalRequestStatusCatalog::outboundWorkFinishedPendingReviewPayload();
        $this->send($application, $canonical, $comment, $performedByLogin);
    }

    /**
     * @param  array{status: string, status_code: string, status_id: int}  $canonical
     */
    private function send(Application $application, array $canonical, ?string $comment, string $performedByLogin): void
    {
        $url = trim((string) config('monitoring_requests.outgoing_status_url'));
        $token = trim((string) config('monitoring_requests.outgoing_token'));
        if ($url === '' || $token === '') {
            throw new \RuntimeException('Не настроена исходящая интеграция статусов (URL/токен).');
        }
        if (! is_numeric($application->external_id)) {
            throw new \RuntimeException('У заявки отсутствует внешний request_id для отправки статуса.');
        }

        $eventId = (string) Str::uuid();
        $payload = [
            'request_id' => (int) $application->external_id,
            'status' => $canonical['status'],
            'status_code' => $canonical['status_code'],
            'status_id' => $canonical['status_id'],
            'event_id' => $eventId,
            'event_time' => now()->toIso8601String(),
            'login' => trim($performedByLogin),
        ];
        $trimmedComment = trim((string) $comment);
        if ($trimmedComment !== '') {
            $payload['comment'] = $trimmedComment;
            $payload['completion_comment'] = $trimmedComment;
        }

        $response = Http::connectTimeout((int) config('monitoring_requests.outgoing_connect_timeout', 3))
            ->timeout((int) config('monitoring_requests.outgoing_timeout', 10))
            ->retry(
                (int) config('monitoring_requests.outgoing_retry_times', 2),
                (int) config('monitoring_requests.outgoing_retry_sleep_ms', 300),
            )
            ->withHeaders([
                'X-Integration-Token' => $token,
                'Authorization' => 'Bearer '.$token,
            ])
            ->acceptJson()
            ->post($url, $payload);

        if (! $response->successful()) {
            throw new \RuntimeException('Внешняя система вернула '.$response->status().': '.$response->body());
        }
    }
}
