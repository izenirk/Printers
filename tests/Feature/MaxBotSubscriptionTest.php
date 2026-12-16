<?php

namespace Tests\Feature;

use App\Jobs\NotifyNewApplicationInMaxJob;
use App\Models\Application;
use App\Models\User;
use App\Services\Max\MaxBotRecipientResolver;
use App\Services\Max\MaxBotSubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MaxBotSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_subscribe_links_max_user_id_to_senior(): void
    {
        $senior = User::query()->create([
            'first_name' => 'Старший',
            'last_name' => 'Тестов',
            'login' => 'senior_test',
            'role' => true,
        ]);

        $result = app(MaxBotSubscriptionService::class)->subscribe(555001, 'senior_test');

        $this->assertTrue($result['ok']);
        $senior->refresh();
        $this->assertSame(555001, $senior->max_user_id);

        $ids = app(MaxBotRecipientResolver::class)->notifyUserIds();
        $this->assertContains(555001, $ids);
    }

    public function test_subscribe_rejects_non_senior(): void
    {
        User::query()->create([
            'first_name' => 'Младший',
            'last_name' => 'Тестов',
            'login' => 'junior_test',
            'role' => false,
        ]);

        $result = app(MaxBotSubscriptionService::class)->subscribe(555002, 'junior_test');

        $this->assertFalse($result['ok']);
        $this->assertDatabaseMissing('users', [
            'login' => 'junior_test',
            'max_user_id' => 555002,
        ]);
    }

    public function test_unsubscribe_clears_max_user_id(): void
    {
        User::query()->create([
            'first_name' => 'Старший',
            'last_name' => 'Тестов',
            'login' => 'senior_unsub',
            'role' => true,
            'max_user_id' => 555003,
        ]);

        $result = app(MaxBotSubscriptionService::class)->unsubscribe(555003);

        $this->assertTrue($result['ok']);
        $this->assertDatabaseHas('users', [
            'login' => 'senior_unsub',
            'max_user_id' => null,
        ]);
    }

    public function test_job_sends_to_subscribed_seniors_from_database(): void
    {
        config([
            'max_bot.enabled' => true,
            'max_bot.token' => 'test-token',
            'max_bot.api_base' => 'https://platform-api.max.ru',
            'max_bot.retry_times' => 0,
            'max_bot.notify_user_ids' => [],
            'max_bot.notify_subscribed_seniors' => true,
            'app.url' => 'http://test.local',
        ]);

        Http::fake([
            'https://platform-api.max.ru/messages*' => Http::response(['message' => []], 200),
        ]);

        $senior = User::query()->create([
            'first_name' => 'Иван',
            'last_name' => 'Иванов',
            'login' => 'senior_job',
            'role' => true,
            'max_user_id' => 777888,
        ]);

        $application = Application::withoutEvents(fn () => Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $senior->id,
        ]));

        $job = new NotifyNewApplicationInMaxJob($application->id);
        $job->handle(
            app(\App\Services\Max\MaxBotClient::class),
            app(\App\Services\Max\NewApplicationMessageBuilder::class),
            app(MaxBotRecipientResolver::class),
        );

        Http::assertSent(function ($request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return ($query['user_id'] ?? null) == 777888;
        });
    }
}
