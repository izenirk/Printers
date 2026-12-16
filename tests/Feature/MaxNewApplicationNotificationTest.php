<?php

namespace Tests\Feature;

use App\Jobs\NotifyNewApplicationInMaxJob;
use App\Models\Application;
use App\Models\User;
use App\Services\Max\MaxBotRecipientResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class MaxNewApplicationNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'max_bot.enabled' => true,
            'max_bot.token' => 'test-max-token',
            'max_bot.notify_user_ids' => [111],
            'max_bot.notify_subscribed_seniors' => true,
            'max_bot.api_base' => 'https://platform-api.max.ru',
            'max_bot.retry_times' => 0,
            'app.url' => 'http://test.local',
        ]);
    }

    public function test_it_dispatches_job_when_application_created_with_new_status(): void
    {
        Queue::fake();

        $user = $this->createUser();

        Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
        ]);

        Queue::assertPushed(NotifyNewApplicationInMaxJob::class);
    }

    public function test_it_does_not_dispatch_job_for_at_work_status(): void
    {
        Queue::fake();

        $user = $this->createUser();

        Application::query()->create([
            'status' => 'at_work',
            'id_devices' => null,
            'id_users' => $user->id,
        ]);

        Queue::assertNotPushed(NotifyNewApplicationInMaxJob::class);
    }

    public function test_it_does_not_dispatch_job_when_max_bot_disabled(): void
    {
        Queue::fake();
        config(['max_bot.enabled' => false]);

        $user = $this->createUser();

        Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
        ]);

        Queue::assertNotPushed(NotifyNewApplicationInMaxJob::class);
    }

    public function test_job_sends_message_to_config_and_subscribed_users(): void
    {
        config([
            'monitoring_requests.fetch_request_url' => '',
            'monitoring_requests.fetch_request_token' => '',
        ]);

        Http::fake([
            'https://platform-api.max.ru/messages*' => Http::response(['message' => ['mid' => '1']], 200),
        ]);

        User::query()->create([
            'first_name' => 'Старший',
            'last_name' => 'Два',
            'login' => 'senior_two',
            'role' => true,
            'max_user_id' => 222,
        ]);

        $user = $this->createUser();

        $application = Application::withoutEvents(fn () => Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
        ]));

        $job = new NotifyNewApplicationInMaxJob($application->id);
        $job->handle(
            app(\App\Services\Max\MaxBotClient::class),
            app(\App\Services\Max\NewApplicationMessageBuilder::class),
            app(MaxBotRecipientResolver::class),
        );

        Http::assertSentCount(2);

        foreach ([111, 222] as $userId) {
            Http::assertSent(function ($request) use ($application, $userId) {
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

                $text = (string) ($request->data()['text'] ?? '');

                return ($query['user_id'] ?? null) == $userId
                    && str_contains($text, 'Новая заявка')
                    && str_contains($text, 'Инициатор:')
                    && ! str_contains($text, 'Исполнитель:');
            });
        }
    }

    public function test_job_skips_send_when_no_recipients(): void
    {
        Http::fake();
        config([
            'max_bot.notify_user_ids' => [],
            'max_bot.notify_subscribed_seniors' => true,
        ]);

        $user = $this->createUser();
        $application = Application::withoutEvents(fn () => Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
        ]));

        $job = new NotifyNewApplicationInMaxJob($application->id);
        $job->handle(
            app(\App\Services\Max\MaxBotClient::class),
            app(\App\Services\Max\NewApplicationMessageBuilder::class),
            app(MaxBotRecipientResolver::class),
        );

        Http::assertNothingSent();
    }

    public function test_job_does_not_send_incomplete_external_message_after_retries(): void
    {
        config([
            'monitoring_requests.fetch_request_url' => 'http://external.test/requests/{id}',
            'monitoring_requests.fetch_request_token' => 'token',
        ]);

        Http::fake([
            'http://external.test/requests/*' => Http::response([], 404),
            'https://platform-api.max.ru/messages*' => Http::response(['message' => ['mid' => '1']], 200),
        ]);

        $user = $this->createUser();
        $application = Application::withoutEvents(fn () => Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
            'external_source' => 'external_requests',
            'external_id' => 501,
        ]));

        $job = new class($application->id) extends NotifyNewApplicationInMaxJob
        {
            public int $tries = 1;
        };

        $job->handle(
            app(\App\Services\Max\MaxBotClient::class),
            app(\App\Services\Max\NewApplicationMessageBuilder::class),
            app(MaxBotRecipientResolver::class),
        );

        Http::assertNotSent(fn ($request) => str_contains((string) $request->url(), '/messages'));
    }

    public function test_external_upsert_does_not_dispatch_second_notification(): void
    {
        Queue::fake();

        $executor = $this->createUser();
        config([
            'monitoring_requests.requests_incoming_token' => 'ext-token',
        ]);

        $payload = [
            'request_id' => 808,
            'status' => 'Согласована',
            'user_assigner' => ['login' => $executor->login],
        ];
        $headers = ['Authorization' => 'Bearer ext-token'];

        $this->postJson('/api/integrations/external-requests', $payload, $headers)
            ->assertStatus(201);

        Queue::assertPushed(NotifyNewApplicationInMaxJob::class, 1);

        $this->postJson('/api/integrations/external-requests', $payload, $headers)
            ->assertOk();

        Queue::assertPushed(NotifyNewApplicationInMaxJob::class, 1);
    }

    private function createUser(): User
    {
        return User::query()->create([
            'first_name' => 'Иван',
            'last_name' => 'Иванов',
            'login' => 'user_'.random_int(1000, 9999),
            'role' => false,
        ]);
    }
}
