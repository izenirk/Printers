<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExternalRequestInboundApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_application_from_external_payload(): void
    {
        $executor = $this->createExecutor();
        config([
            'monitoring_requests.requests_incoming_token' => 'ext-token',
        ]);

        $response = $this->postJson('/api/integrations/external-requests', [
            'request_id' => 101,
            'status' => 'Согласована',
            'created_at' => '2026-04-29T10:00:00+08:00',
            'updated_at' => '2026-04-29T10:10:00+08:00',
            'data' => [
                'Что распечатать и для чего' => 'Печать договора',
            ],
            'request_layout' => [
                'title' => 'Печать',
                'category' => 'орг. техника',
            ],
            'creator' => [
                'fio' => 'Создатель Заявки',
                'login' => $executor->login,
            ],
            'user_assigner' => [
                'login' => $executor->login,
            ],
        ], [
            'Authorization' => 'Bearer ext-token',
        ]);

        $response->assertStatus(201)->assertJson([
            'upserted' => true,
            'request_id' => 101,
        ]);
        $this->assertDatabaseHas('applications', [
            'external_source' => 'external_requests',
            'external_id' => 101,
            'id_devices' => null,
            'id_users' => $executor->id,
            'status' => 'new',
            'external_initiator_name' => 'Создатель Заявки ('.$executor->login.')',
        ]);

        $application = Application::query()
            ->where('external_id', 101)
            ->firstOrFail();
        $this->assertSame('Печать', $application->external_inbound_snapshot['request_layout']['title'] ?? null);
    }

    public function test_it_upserts_by_request_id_without_duplicates(): void
    {
        $executor = $this->createExecutor();
        config([
            'monitoring_requests.requests_incoming_token' => 'ext-token',
        ]);

        Application::query()->create([
            'status' => 'at_work',
            'id_devices' => null,
            'id_users' => $executor->id,
            'external_source' => 'external_requests',
            'external_id' => 777,
        ]);

        $this->postJson('/api/integrations/external-requests', [
            'request_id' => 777,
            'status' => 'Утверждена',
            'data' => ['Что распечатать и для чего' => 'Новое имя'],
            'user_assigner' => ['login' => $executor->login],
        ], [
            'Authorization' => 'Bearer ext-token',
        ])->assertOk();

        $this->assertSame(1, Application::query()->where('external_source', 'external_requests')->where('external_id', 777)->count());
        $this->assertDatabaseHas('applications', [
            'external_source' => 'external_requests',
            'external_id' => 777,
            'id_users' => $executor->id,
        ]);
    }

    public function test_it_returns_401_for_invalid_token(): void
    {
        config([
            'monitoring_requests.requests_incoming_token' => 'ext-token',
        ]);

        $this->postJson('/api/integrations/external-requests', [
            'request_id' => 1,
            'status' => 'Утверждена',
        ], [
            'Authorization' => 'Bearer wrong-token',
        ])->assertStatus(401);
    }

    public function test_it_creates_application_without_executor_when_assigner_unknown(): void
    {
        config([
            'monitoring_requests.requests_incoming_token' => 'ext-token',
        ]);

        $this->postJson('/api/integrations/external-requests', [
            'request_id' => 12,
            'status' => 'Утверждена',
            'creator' => ['login' => 'jurist'],
            'user_assigner' => ['login' => 'another_unknown_user'],
            'division_assigner' => ['id' => 3, 'name' => 'Организационная техника'],
        ], [
            'Authorization' => 'Bearer ext-token',
        ])->assertStatus(201)->assertJson([
            'upserted' => true,
            'request_id' => 12,
        ]);

        $this->assertDatabaseHas('applications', [
            'external_source' => 'external_requests',
            'external_id' => 12,
            'id_users' => null,
            'status' => 'new',
        ]);
    }

    public function test_it_creates_application_with_division_assigner_without_executor(): void
    {
        config([
            'monitoring_requests.requests_incoming_token' => 'ext-token',
        ]);

        $response = $this->postJson('/api/integrations/external-requests', [
            'request_id' => 123,
            'status' => 'Approved',
            'status_code' => 'approved',
            'status_id' => 3,
            'created_at' => '2026-05-30T12:00:00+00:00',
            'registered_at' => '2026-05-28T00:00:00+00:00',
            'display_date' => '2026-05-28T00:00:00+00:00',
            'updated_at' => '2026-05-30T12:00:00+00:00',
            'request_layout_title' => 'Обслуживание принтера',
            'request_layout' => [
                'id' => 10,
                'title' => 'Обслуживание принтера',
                'type' => 'workflow',
                'request_category_id' => 5,
                'category' => ['id' => 5, 'name' => 'Обслуживание принтера'],
            ],
            'creator' => [
                'id' => 42,
                'login' => 'MusintcevaMA',
            ],
            'user_assigner' => null,
            'division_assigner' => [
                'id' => 3,
                'name' => 'Организационная техника',
            ],
        ], [
            'Authorization' => 'Bearer ext-token',
        ]);

        $response->assertStatus(201)->assertJson([
            'upserted' => true,
            'request_id' => 123,
        ]);

        $this->assertDatabaseHas('applications', [
            'external_source' => 'external_requests',
            'external_id' => 123,
            'id_users' => null,
            'status' => 'new',
        ]);

        $application = Application::query()->where('external_id', 123)->firstOrFail();
        $this->assertSame('2026-05-28', $application->display_date?->toDateString());
        $snapshot = $application->external_inbound_snapshot;
        $this->assertSame('Обслуживание принтера', $snapshot['request_layout_title'] ?? null);
        $this->assertSame('2026-05-28T00:00:00+00:00', $snapshot['registered_at'] ?? null);
        $this->assertSame('Организационная техника', $snapshot['division_assigner']['name'] ?? null);
        $this->assertSame('MusintcevaMA', $snapshot['creator']['login'] ?? null);
    }

    public function test_it_updates_existing_application_without_executor_resolution(): void
    {
        $executor = $this->createExecutor();
        config([
            'monitoring_requests.requests_incoming_token' => 'ext-token',
        ]);

        Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $executor->id,
            'external_source' => 'external_requests',
            'external_id' => 888,
        ]);

        $this->postJson('/api/integrations/external-requests', [
            'request_id' => 888,
            'status' => 'Утверждена',
            'creator' => ['login' => 'unknown_user'],
            'user_assigner' => null,
            'division_assigner' => ['id' => 3, 'name' => 'Организационная техника'],
        ], [
            'Authorization' => 'Bearer ext-token',
        ])->assertOk();

        $this->assertDatabaseHas('applications', [
            'external_source' => 'external_requests',
            'external_id' => 888,
            'id_users' => $executor->id,
        ]);
    }

    public function test_it_maps_status_id_from_webhook_to_local_status(): void
    {
        $executor = $this->createExecutor();
        config([
            'monitoring_requests.requests_incoming_token' => 'ext-token',
        ]);

        $this->postJson('/api/integrations/external-requests', [
            'request_id' => 303,
            'status' => 'В работе',
            'status_id' => 5,
            'status_code' => 'in_progress',
            'user_assigner' => ['login' => $executor->login],
        ], [
            'Authorization' => 'Bearer ext-token',
        ])->assertStatus(201);

        $this->assertDatabaseHas('applications', [
            'external_source' => 'external_requests',
            'external_id' => 303,
            'status' => 'at_work',
            'id_users' => $executor->id,
        ]);
    }

    public function test_admin_return_to_work_on_inbound_endpoint_sets_at_work_and_reason(): void
    {
        $executor = $this->createExecutor();
        $other = $this->createExecutor();
        config([
            'monitoring_requests.requests_incoming_token' => 'ext-token',
        ]);

        $application = Application::query()->create([
            'status' => 'completed',
            'id_devices' => null,
            'id_users' => $executor->id,
            'external_source' => 'external_requests',
            'external_id' => 9001,
            'completion_comment' => 'Старое',
        ]);

        $response = $this->postJson('/api/integrations/external-requests', [
            'event' => 'admin_return_to_work',
            'request_id' => 9001,
            'status_code' => 'in_progress',
            'status_id' => 5,
            'status' => 'В работе',
            'comment' => 'Нужна доработка по заявке.',
            'assignee_login' => $other->login,
            'updated_at' => '2026-05-06T12:00:00+00:00',
        ], [
            'Authorization' => 'Bearer ext-token',
        ]);

        $response->assertOk()->assertJson([
            'message' => 'Return to work applied.',
            'request_id' => 9001,
            'upserted' => true,
        ]);

        $this->assertDatabaseHas('applications', [
            'id' => $application->id,
            'status' => 'returned_to_work',
            'id_users' => $other->id,
            'completion_comment' => null,
            'return_to_work_reason' => 'Нужна доработка по заявке.',
        ]);
    }

    public function test_admin_return_to_work_returns_422_when_application_missing(): void
    {
        config([
            'monitoring_requests.requests_incoming_token' => 'ext-token',
        ]);

        $this->postJson('/api/integrations/external-requests', [
            'event' => 'admin_return_to_work',
            'request_id' => 999999,
            'comment' => 'x',
        ], [
            'Authorization' => 'Bearer ext-token',
        ])->assertStatus(422)->assertJsonValidationErrors(['request_id']);
    }

    public function test_it_accepts_new_canonical_work_type_titles(): void
    {
        $executor = $this->createExecutor();
        config([
            'monitoring_requests.requests_incoming_token' => 'ext-token',
        ]);

        $this->postJson('/api/integrations/external-requests', [
            'request_id' => 501,
            'status' => 'Согласована',
            'request_layout' => [
                'title' => 'Обслуживание принтера',
            ],
            'user_assigner' => ['login' => $executor->login],
        ], [
            'Authorization' => 'Bearer ext-token',
        ])->assertStatus(201);

        $this->postJson('/api/integrations/external-requests', [
            'request_id' => 502,
            'status' => 'Согласована',
            'request_layout' => [
                'title' => 'Печать на принтере',
            ],
            'user_assigner' => ['login' => $executor->login],
        ], [
            'Authorization' => 'Bearer ext-token',
        ])->assertStatus(201);

        $this->assertDatabaseHas('applications', [
            'external_id' => 501,
            'status' => 'new',
        ]);
        $this->assertDatabaseHas('applications', [
            'external_id' => 502,
            'status' => 'new',
        ]);
    }

    public function test_it_rejects_unsupported_work_type_on_create(): void
    {
        $executor = $this->createExecutor();
        config([
            'monitoring_requests.requests_incoming_token' => 'ext-token',
        ]);

        $this->postJson('/api/integrations/external-requests', [
            'request_id' => 503,
            'status' => 'Согласована',
            'request_layout' => [
                'title' => 'Установка ПО',
            ],
            'user_assigner' => ['login' => $executor->login],
        ], [
            'Authorization' => 'Bearer ext-token',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['request_layout.title']);

        $this->assertDatabaseMissing('applications', [
            'external_source' => 'external_requests',
            'external_id' => 503,
        ]);
    }

    public function test_it_accepts_array_layout_fields_without_errors(): void
    {
        $executor = $this->createExecutor();
        config([
            'monitoring_requests.requests_incoming_token' => 'ext-token',
        ]);

        $response = $this->postJson('/api/integrations/external-requests', [
            'request_id' => 202,
            'status' => 'Согласована',
            'request_layout' => [
                'title' => ['name' => 'Печать'],
                'category' => ['name' => 'Оргтехника', 'id' => 5],
            ],
            'user_assigner' => [
                'login' => $executor->login,
            ],
        ], [
            'Authorization' => 'Bearer ext-token',
        ]);

        $response->assertStatus(201)->assertJson([
            'upserted' => true,
            'request_id' => 202,
        ]);
        $this->assertDatabaseHas('applications', [
            'external_source' => 'external_requests',
            'external_id' => 202,
            'id_users' => $executor->id,
        ]);
    }

    private function createExecutor(): User
    {
        return User::query()->create([
            'first_name' => 'Петр',
            'last_name' => 'Петров',
            'login' => 'executor_'.random_int(1000, 9999),
            'role' => false,
        ]);
    }
}
