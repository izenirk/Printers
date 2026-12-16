<?php

namespace App\Services\Max;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MaxBotClient
{
    public function hasToken(): bool
    {
        return trim((string) config('max_bot.token')) !== '';
    }

    public function isConfigured(): bool
    {
        if (! config('max_bot.enabled')) {
            return false;
        }

        return $this->hasToken();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listChats(int $count = 50, ?int $marker = null): array
    {
        $this->ensureToken();

        $query = ['count' => max(1, min(100, $count))];
        if ($marker !== null) {
            $query['marker'] = $marker;
        }

        $response = $this->request('get', '/chats', $query);

        if (! $response->successful()) {
            throw new \RuntimeException('MAX API /chats вернул '.$response->status().': '.$response->body());
        }

        $chats = $response->json('chats');
        if (! is_array($chats)) {
            return [];
        }

        return $chats;
    }

    /**
     * @return array{updates: array<int, array<string, mixed>>, marker: int|null}
     */
    public function getUpdates(
        int $timeout = 30,
        int $limit = 100,
        ?int $marker = null,
        ?string $types = null,
    ): array {
        $this->ensureToken();

        $timeout = max(0, min(90, $timeout));
        $limit = max(1, min(1000, $limit));

        $query = [
            'timeout' => $timeout,
            'limit' => $limit,
        ];
        if ($marker !== null) {
            $query['marker'] = $marker;
        }
        if ($types !== null && $types !== '') {
            $query['types'] = $types;
        }

        $httpTimeout = $timeout + (int) config('max_bot.connect_timeout', 3) + 5;

        $response = $this->request('get', '/updates', $query, null, $httpTimeout, retry: false);

        if (! $response->successful()) {
            throw new \RuntimeException('MAX API /updates вернул '.$response->status().': '.$response->body());
        }

        $updates = $response->json('updates');
        if (! is_array($updates)) {
            $updates = [];
        }

        $nextMarker = $response->json('marker');

        return [
            'updates' => array_values(array_filter($updates, 'is_array')),
            'marker' => is_numeric($nextMarker) ? (int) $nextMarker : null,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listSubscriptions(): array
    {
        $this->ensureToken();

        $response = $this->request('get', '/subscriptions', []);

        if (! $response->successful()) {
            throw new \RuntimeException('MAX API /subscriptions вернул '.$response->status().': '.$response->body());
        }

        $subscriptions = $response->json('subscriptions');
        if (! is_array($subscriptions)) {
            return [];
        }

        return array_values(array_filter($subscriptions, 'is_array'));
    }

    public function deleteSubscription(string $url): bool
    {
        $this->ensureToken();

        $response = $this->request('delete', '/subscriptions', ['url' => $url]);

        if (! $response->successful()) {
            throw new \RuntimeException('MAX API DELETE /subscriptions вернул '.$response->status().': '.$response->body());
        }

        return (bool) $response->json('success', true);
    }

    /**
     * @return int Количество удалённых подписок.
     */
    public function deleteAllSubscriptions(): int
    {
        $removed = 0;
        foreach ($this->listSubscriptions() as $subscription) {
            $url = trim((string) ($subscription['url'] ?? ''));
            if ($url === '') {
                continue;
            }
            $this->deleteSubscription($url);
            $removed++;
        }

        return $removed;
    }

    /**
     * @param  array<int, mixed>|null  $attachments
     */
    public function sendMessageToUser(int $userId, string $text, ?array $attachments = null, ?string $format = 'markdown'): void
    {
        $this->sendMessage(['user_id' => $userId], $text, $attachments, $format);
    }

    /**
     * @param  array<int, mixed>|null  $attachments
     */
    public function sendMessageToChat(int $chatId, string $text, ?array $attachments = null, ?string $format = 'markdown'): void
    {
        $this->sendMessage(['chat_id' => $chatId], $text, $attachments, $format);
    }

    /**
     * @param  array<string, int>  $recipientQuery  user_id или chat_id
     * @param  array<int, mixed>|null  $attachments
     */
    private function sendMessage(array $recipientQuery, string $text, ?array $attachments = null, ?string $format = 'markdown'): void
    {
        $this->ensureToken();

        $body = ['text' => $text];
        if ($attachments !== null && $attachments !== []) {
            $body['attachments'] = $attachments;
        }
        if ($format !== null && $format !== '') {
            $body['format'] = $format;
        }

        $response = $this->request('post', '/messages', $recipientQuery, $body);

        if (! $response->successful()) {
            Log::warning('MAX Bot API: не удалось отправить сообщение', [
                'recipient' => $recipientQuery,
                'status' => $response->status(),
                'body' => $response->body(),
            ]);

            throw new \RuntimeException('MAX API /messages вернул '.$response->status().': '.$response->body());
        }
    }

    private function ensureToken(): void
    {
        if (! $this->hasToken()) {
            throw new \RuntimeException('MAX_BOT_TOKEN не задан.');
        }
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<string, mixed>|null  $json
     */
    private function request(
        string $method,
        string $path,
        array $query = [],
        ?array $json = null,
        ?int $timeout = null,
        bool $retry = true,
    ): Response {
        $url = rtrim((string) config('max_bot.api_base'), '/').$path;
        $token = trim((string) config('max_bot.token'));

        $pending = $this->pendingRequest($timeout, $retry)
            ->withHeaders([
                'Authorization' => $token,
            ])
            ->acceptJson();

        return match ($method) {
            'get' => $pending->get($url, $query),
            'delete' => $pending->delete($url, $query),
            'post' => $pending->post($url.'?'.http_build_query($query), $json ?? []),
            default => throw new \InvalidArgumentException('Unsupported HTTP method: '.$method),
        };
    }

    private function pendingRequest(?int $timeout = null, bool $retry = true): PendingRequest
    {
        $pending = Http::connectTimeout((int) config('max_bot.connect_timeout', 3))
            ->timeout($timeout ?? (int) config('max_bot.timeout', 10));

        if ($retry) {
            $pending = $pending->retry(
                (int) config('max_bot.retry_times', 2),
                (int) config('max_bot.retry_sleep_ms', 300),
            );
        }

        if (! config('max_bot.verify_ssl', true)) {
            $pending = $pending->withoutVerifying();
        }

        return $pending;
    }
}
