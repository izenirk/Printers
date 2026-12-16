<?php

namespace Tests\Feature;

use App\Services\Max\MaxBotClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MaxPollUpdatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_updates_returns_updates_and_marker(): void
    {
        config([
            'max_bot.token' => 'test-token',
            'max_bot.api_base' => 'https://platform-api.max.ru',
            'max_bot.verify_ssl' => true,
        ]);

        Http::fake([
            'https://platform-api.max.ru/updates*' => Http::response([
                'updates' => [
                    ['update_type' => 'message_created', 'chat_id' => 1],
                ],
                'marker' => 42,
            ], 200),
        ]);

        $result = app(MaxBotClient::class)->getUpdates(5, 10, null);

        $this->assertCount(1, $result['updates']);
        $this->assertSame(42, $result['marker']);
        $this->assertSame('message_created', $result['updates'][0]['update_type']);

        Http::assertSent(function ($request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return str_contains($request->url(), '/updates')
                && ($query['timeout'] ?? null) == 5
                && ($query['limit'] ?? null) == 10
                && $request->hasHeader('Authorization', 'test-token');
        });
    }

    public function test_poll_once_processes_updates(): void
    {
        config([
            'max_bot.token' => 'test-token',
            'max_bot.api_base' => 'https://platform-api.max.ru',
            'max_bot.verify_ssl' => true,
            'max_bot.enabled' => false,
            'max_bot.notify_user_ids' => [],
        ]);

        Http::fake([
            'https://platform-api.max.ru/subscriptions*' => Http::response(['subscriptions' => []], 200),
            'https://platform-api.max.ru/updates*' => Http::response([
                'updates' => [
                    [
                        'update_type' => 'bot_started',
                        'user' => ['user_id' => 99, 'name' => 'Иван'],
                        'payload' => null,
                    ],
                ],
                'marker' => 1,
            ], 200),
            'https://platform-api.max.ru/messages*' => Http::response(['message' => []], 200),
        ]);

        $this->artisan('max:poll', ['--once' => true, '--timeout' => 1])
            ->assertSuccessful()
            ->expectsOutputToContain('[MAX] bot_started');

        Http::assertSent(fn ($request) => str_contains($request->url(), '/updates'));
        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/messages')) {
                return false;
            }

            return str_contains((string) ($request->data()['text'] ?? ''), '/subscribe');
        });
    }

    public function test_unsubscribe_removes_webhooks_before_poll(): void
    {
        config([
            'max_bot.token' => 'test-token',
            'max_bot.api_base' => 'https://platform-api.max.ru',
        ]);

        Http::fake([
            'https://platform-api.max.ru/subscriptions*' => function ($request) {
                if ($request->method() === 'DELETE') {
                    return Http::response(['success' => true], 200);
                }

                return Http::response([
                    'subscriptions' => [['url' => 'https://example.com/hook']],
                ], 200);
            },
            'https://platform-api.max.ru/updates*' => Http::response(['updates' => [], 'marker' => null], 200),
        ]);

        $this->artisan('max:poll', ['--once' => true, '--unsubscribe' => true])
            ->assertSuccessful()
            ->expectsOutputToContain('Удалено Webhook-подписок: 1');

        Http::assertSent(fn ($request) => str_contains($request->url(), '/subscriptions'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/updates'));
    }

    public function test_list_chats_works_with_ssl_verification_disabled(): void
    {
        config([
            'max_bot.token' => 'test-token',
            'max_bot.api_base' => 'https://platform-api.max.ru',
            'max_bot.verify_ssl' => false,
        ]);

        Http::fake([
            'https://platform-api.max.ru/chats*' => Http::response(['chats' => []], 200),
        ]);

        $chats = app(MaxBotClient::class)->listChats();
        $this->assertSame([], $chats);
    }
}
