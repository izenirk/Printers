<?php

namespace App\Console\Commands;

use App\Services\Max\MaxBotClient;
use Illuminate\Console\Command;

class MaxListChatsCommand extends Command
{
    protected $signature = 'max:list-chats
                            {--count=50 : Количество чатов на страницу (1–100)}';

    protected $description = 'Список чатов MAX с ботом (справочно; для уведомлений используйте MAX_NOTIFY_USER_IDS).';

    public function handle(MaxBotClient $client): int
    {
        $token = trim((string) config('max_bot.token'));
        if ($token === '') {
            $this->error('Задайте MAX_BOT_TOKEN в .env (платформа MAX → Чат-боты → Интеграция).');

            return self::FAILURE;
        }

        try {
            $chats = $client->listChats((int) $this->option('count'));
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($chats === []) {
            $this->warn('Чатов не найдено. Добавьте бота в групповой чат в MAX и повторите команду.');

            return self::SUCCESS;
        }

        $rows = [];
        foreach ($chats as $chat) {
            if (! is_array($chat)) {
                continue;
            }
            $chatId = $chat['chat_id'] ?? $chat['id'] ?? null;
            $title = $chat['title'] ?? $chat['name'] ?? '—';
            $type = $chat['type'] ?? $chat['chat_type'] ?? '';
            $rows[] = [
                (string) $chatId,
                is_string($title) ? $title : json_encode($title, JSON_UNESCAPED_UNICODE),
                (string) $type,
            ];
        }

        $this->table(['chat_id', 'название', 'тип'], $rows);
        $this->newLine();
        $this->line('Для личных уведомлений: user_id из «php artisan max:poll --once» → MAX_NOTIFY_USER_IDS в .env.');

        return self::SUCCESS;
    }
}
