<?php

namespace App\Console\Commands;

use App\Services\Max\MaxBotClient;
use App\Services\Max\MaxUpdateHandler;
use Illuminate\Console\Command;

class MaxPollUpdatesCommand extends Command
{
    protected $signature = 'max:poll
                            {--timeout= : Тайм-аут long polling в секундах (0–90)}
                            {--limit= : Максимум обновлений за запрос (1–1000)}
                            {--types= : Фильтр типов, через запятую (message_created,bot_started,...)}
                            {--once : Один запрос /updates и выход}
                            {--unsubscribe : Удалить Webhook-подписки перед опросом}';

    protected $description = 'Long Polling: получение событий MAX Bot API (GET /updates). Только для разработки.';

    public function handle(MaxBotClient $client, MaxUpdateHandler $handler): int
    {
        if (! $client->hasToken()) {
            $this->error('Задайте MAX_BOT_TOKEN в .env.');

            return self::FAILURE;
        }

        if ((bool) $this->option('unsubscribe')) {
            $this->unsubscribeWebhooks($client);
        } else {
            $this->warnAboutActiveWebhooks($client);
        }

        $timeout = (int) ($this->option('timeout') ?: config('max_bot.updates_timeout', 30));
        $limit = (int) ($this->option('limit') ?: config('max_bot.updates_limit', 100));
        $types = $this->option('types');
        $types = is_string($types) && $types !== '' ? $types : null;
        $once = (bool) $this->option('once');

        $marker = null;

        $this->info('Long Polling запущен. Остановка: Ctrl+C.');
        if (! config('max_bot.verify_ssl', true)) {
            $this->warn('Проверка SSL отключена (MAX_BOT_VERIFY_SSL=false).');
        }

        do {
            try {
                $result = $client->getUpdates($timeout, $limit, $marker, $types);
            } catch (\Throwable $e) {
                $this->error($e->getMessage());
                sleep(3);

                continue;
            }

            foreach ($result['updates'] as $update) {
                if (! is_array($update)) {
                    continue;
                }

                $type = (string) ($update['update_type'] ?? 'unknown');
                $this->line('[MAX] '.$type);

                try {
                    $handler->handle($update);
                } catch (\Throwable $e) {
                    $this->error('Ошибка обработки: '.$e->getMessage());
                }
            }

            if ($result['marker'] !== null) {
                $marker = $result['marker'];
            }
        } while (! $once);

        return self::SUCCESS;
    }

    private function unsubscribeWebhooks(MaxBotClient $client): void
    {
        try {
            $removed = $client->deleteAllSubscriptions();
        } catch (\Throwable $e) {
            $this->error('Не удалось удалить Webhook-подписки: '.$e->getMessage());

            return;
        }

        if ($removed > 0) {
            $this->info("Удалено Webhook-подписок: {$removed}.");
        } else {
            $this->comment('Активных Webhook-подписок не найдено.');
        }
    }

    private function warnAboutActiveWebhooks(MaxBotClient $client): void
    {
        try {
            $subscriptions = $client->listSubscriptions();
        } catch (\Throwable) {
            return;
        }

        if ($subscriptions === []) {
            return;
        }

        $urls = array_map(
            fn (array $s) => (string) ($s['url'] ?? '?'),
            $subscriptions,
        );

        $this->warn(
            'Активен Webhook — Long Polling может не работать. '.
            'Запустите с --unsubscribe или удалите подписки вручную.'
        );
        $this->line('Подписки: '.implode(', ', $urls));
    }
}
