<?php

namespace App\Services\ExternalMonitoring;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Support\Facades\Http;

class ExternalRequestDetailsFetcher
{
    /**
     * GET к серверу заявок: в ответе в `request` ориентируйтесь на `status_code` и `status_id`;
     * поле `status` (русское имя) — для отображения.
     */
    public function fetchById(int $requestId): array
    {
        $urlTemplate = trim((string) config('monitoring_requests.fetch_request_url'));
        $token = trim((string) config('monitoring_requests.fetch_request_token'));
        if ($urlTemplate === '' || $token === '') {
            throw new \RuntimeException('Не настроен endpoint/token для чтения данных внешней заявки.');
        }

        $url = str_contains($urlTemplate, '{id}')
            ? str_replace('{id}', (string) $requestId, $urlTemplate)
            : $urlTemplate;

        try {
            $response = Http::connectTimeout((int) config('monitoring_requests.fetch_request_connect_timeout', 3))
                ->timeout((int) config('monitoring_requests.fetch_request_timeout', 6))
                ->withToken($token)
                ->acceptJson()
                ->get($url, [
                    'request_id' => $requestId,
                ]);
        } catch (ConnectionException $e) {
            throw new \RuntimeException('Нет связи с внешней системой.');
        }

        if (! $response->successful()) {
            throw new \RuntimeException('Внешняя система вернула '.$response->status().': '.$response->body());
        }

        $json = $response->json();
        if (! is_array($json)) {
            throw new \RuntimeException('Внешняя система вернула неожиданный формат ответа.');
        }

        return $json;
    }

    /**
     * Параллельная подгрузка деталей внешних заявок для списка (страница пагинации).
     * Ошибки по отдельным id не пробрасываются — в массиве будет null.
     *
     * @param  array<int|string>  $requestIds
     * @return array<int, array<string, mixed>|null> ключ — внешний request_id
     */
    public function fetchManyByIds(array $requestIds): array
    {
        $urlTemplate = trim((string) config('monitoring_requests.fetch_request_url'));
        $token = trim((string) config('monitoring_requests.fetch_request_token'));
        if ($urlTemplate === '' || $token === '') {
            return [];
        }

        $requestIds = array_values(array_unique(array_filter(
            array_map(static fn ($id) => is_numeric($id) ? (int) $id : 0, $requestIds),
            static fn (int $id) => $id > 0,
        )));
        if ($requestIds === []) {
            return [];
        }

        $connectTimeout = (int) config('monitoring_requests.fetch_request_connect_timeout', 3);
        $timeout = (int) config('monitoring_requests.fetch_request_timeout', 6);

        try {
            $responses = Http::pool(function (Pool $pool) use ($requestIds, $urlTemplate, $token, $connectTimeout, $timeout) {
                return collect($requestIds)->map(function (int $id) use ($pool, $urlTemplate, $token, $connectTimeout, $timeout) {
                    $url = str_contains($urlTemplate, '{id}')
                        ? str_replace('{id}', (string) $id, $urlTemplate)
                        : $urlTemplate;

                    return $pool->as((string) $id)
                        ->connectTimeout($connectTimeout)
                        ->timeout($timeout)
                        ->withToken($token)
                        ->acceptJson()
                        ->get($url, [
                            'request_id' => $id,
                        ]);
                })->all();
            });
        } catch (\Throwable) {
            return array_fill_keys($requestIds, null);
        }

        $out = [];
        foreach ($requestIds as $id) {
            $key = (string) $id;
            $response = $responses[$key] ?? null;
            if ($response instanceof \Throwable) {
                $out[$id] = null;

                continue;
            }
            if ($response === null || ! $response->successful()) {
                $out[$id] = null;

                continue;
            }
            $json = $response->json();
            $out[$id] = is_array($json) ? $json : null;
        }

        return $out;
    }
}
