<?php

namespace App\Services\Max;

use Illuminate\Support\Facades\Log;

class MaxUpdateHandler
{
    public function __construct(
        private readonly MaxBotClient $client,
        private readonly MaxBotSubscriptionService $subscription,
    ) {}

    /**
     * @param  array<string, mixed>  $update
     */
    public function handle(array $update): void
    {
        $type = (string) ($update['update_type'] ?? 'unknown');

        Log::info('MAX Bot: получено обновление', [
            'update_type' => $type,
            'update' => $update,
        ]);

        match ($type) {
            'bot_started' => $this->handleWelcome($update),
            'message_created' => $this->handleMessageCreated($update),
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $update
     */
    private function handleWelcome(array $update): void
    {
        $maxUserId = $this->extractUserId($update);
        if ($maxUserId === null) {
            return;
        }

        $this->client->sendMessageToUser($maxUserId, $this->welcomeText());
    }

    /**
     * @param  array<string, mixed>  $update
     */
    private function handleMessageCreated(array $update): void
    {
        $message = is_array($update['message'] ?? null) ? $update['message'] : [];
        $body = is_array($message['body'] ?? null) ? $message['body'] : [];
        $text = trim((string) ($body['text'] ?? ''));

        if ($text === '') {
            return;
        }

        $maxUserId = $this->extractUserId($update) ?? $this->extractUserId($message);
        if ($maxUserId === null) {
            return;
        }

        if (preg_match('/^\/subscribe(?:@\w+)?\s+(\S+)/iu', $text, $m) === 1) {
            $result = $this->subscription->subscribe($maxUserId, $m[1]);
            $this->client->sendMessageToUser($maxUserId, $result['message']);

            return;
        }

        if (preg_match('/^\/unsubscribe(?:@\w+)?\s*$/iu', $text) === 1) {
            $result = $this->subscription->unsubscribe($maxUserId);
            $this->client->sendMessageToUser($maxUserId, $result['message']);

            return;
        }

        if ($text === '/start' || $text === 'start' || str_starts_with($text, '/start ')) {
            $this->client->sendMessageToUser($maxUserId, $this->welcomeText());
        }
    }

    private function welcomeText(): string
    {
        return "Привет! Я бот **СМиУОТ**.\n\n".
            "Чтобы получать уведомления о **новых заявках** в личку MAX, отправьте:\n".
            "`/subscribe ваш_логин`\n\n".
            "Логин — тот же, что при входе в веб-приложение СМиУОТ (только для **старших**).\n\n".
            'Отменить подписку: `/unsubscribe`';
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function extractUserId(array $payload): ?int
    {
        $user = is_array($payload['user'] ?? null) ? $payload['user'] : [];
        $userId = $user['user_id'] ?? $payload['user_id'] ?? null;
        if (is_numeric($userId)) {
            return (int) $userId;
        }

        $message = is_array($payload['message'] ?? null) ? $payload['message'] : [];
        $sender = is_array($message['sender'] ?? null) ? $message['sender'] : [];
        $senderId = $sender['user_id'] ?? null;
        if (is_numeric($senderId)) {
            return (int) $senderId;
        }

        return null;
    }
}
