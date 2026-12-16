<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ExternalRequestStatusEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExternalRequestStatusCallbackTest extends TestCase
{
    use RefreshDatabase;

    public function test_in_progress_status_is_applied(): void
    {
        config(['monitoring_requests.incoming_token' => 'secret-token']);
        $application = $this->createExternalApplication('new');

        $response = $this->postJson('/api/integrations/external-requests/status', [
            'request_id' => $application->id,
            'status' => 'inprogress',
            'login' => 'operator',
            'event_id' => 'evt-1',
        ], [
            'X-Integration-Token' => 'secret-token',
        ]);

        $response->assertOk()->assertJson([
            'already_applied' => false,
            'status' => 'В работе',
            'status_code' => 'in_progress',
            'status_id' => 5,
            'normalized' => 'in_progress',
        ]);
        $this->assertDatabaseHas('applications', [
            'id' => $application->id,
            'status' => 'at_work',
        ]);
    }

    public function test_completed_status_with_comment_is_applied_after_in_progress(): void
    {
        config(['monitoring_requests.incoming_token' => 'secret-token']);
        $application = $this->createExternalApplication('at_work');
        ExternalRequestStatusEvent::query()->create([
            'request_id' => $application->id,
            'event_id' => 'evt-pre',
            'normalized_status' => 'in_progress',
        ]);

        $response = $this->postJson('/api/integrations/external-requests/status', [
            'request_id' => $application->id,
            'status' => 'Выполнена',
            'comment' => 'Работа завершена',
            'event_id' => 'evt-2',
        ], [
            'Authorization' => 'Bearer secret-token',
        ]);

        $response->assertOk()->assertJson([
            'already_applied' => false,
            'status' => 'На проверке выполненой работы',
            'status_code' => 'on_completed_work_review',
            'status_id' => 7,
            'normalized' => 'on_completed_work_review',
        ]);
        $this->assertDatabaseHas('applications', [
            'id' => $application->id,
            'status' => 'completed',
        ]);
    }

    public function test_request_with_wrong_token_returns_401(): void
    {
        config(['monitoring_requests.incoming_token' => 'secret-token']);
        $application = $this->createExternalApplication('at_work');

        $this->postJson('/api/integrations/external-requests/status', [
            'request_id' => $application->id,
            'status' => 'in_progress',
            'login' => 'operator',
            'event_id' => 'evt-3',
        ], [
            'X-Integration-Token' => 'wrong-token',
        ])->assertStatus(401);
    }

    public function test_completed_without_in_progress_returns_422(): void
    {
        config(['monitoring_requests.incoming_token' => 'secret-token']);
        $application = $this->createExternalApplication('new');

        $response = $this->postJson('/api/integrations/external-requests/status', [
            'request_id' => $application->id,
            'status' => 'on_completed_work_review',
            'event_id' => 'evt-4',
        ], [
            'X-Integration-Token' => 'secret-token',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['status']);
    }

    public function test_finds_application_by_external_request_id(): void
    {
        config(['monitoring_requests.incoming_token' => 'secret-token']);
        $user = User::query()->create([
            'first_name' => 'Иван',
            'last_name' => 'Иванов',
            'login' => 'user_'.random_int(1000, 9999),
            'role' => false,
        ]);
        $application = Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
            'external_source' => 'external_requests',
            'external_id' => 4242,
        ]);

        $response = $this->postJson('/api/integrations/external-requests/status', [
            'request_id' => 4242,
            'status' => 'in_progress',
            'login' => 'operator',
            'event_id' => 'evt-ext',
        ], [
            'X-Integration-Token' => 'secret-token',
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('applications', [
            'id' => $application->id,
            'status' => 'at_work',
        ]);
    }

    public function test_status_id_8_maps_to_final_completed(): void
    {
        config(['monitoring_requests.incoming_token' => 'secret-token']);
        $application = $this->createExternalApplication('at_work');
        ExternalRequestStatusEvent::query()->create([
            'request_id' => $application->id,
            'event_id' => 'evt-pre-8',
            'normalized_status' => 'in_progress',
        ]);

        $response = $this->postJson('/api/integrations/external-requests/status', [
            'request_id' => $application->id,
            'status_id' => 8,
            'status' => 'Выполнена',
            'event_id' => 'evt-8',
        ], [
            'X-Integration-Token' => 'secret-token',
        ]);

        $response->assertOk()->assertJson([
            'normalized' => 'completed',
            'status_id' => 8,
            'status_code' => 'completed',
        ]);
        $this->assertDatabaseHas('applications', [
            'id' => $application->id,
            'status' => 'completed',
        ]);
    }

    public function test_status_id_9_returned_to_work_sets_at_work_and_clears_completion_comment(): void
    {
        config(['monitoring_requests.incoming_token' => 'secret-token']);
        $application = $this->createExternalApplication('completed');
        $application->update(['completion_comment' => 'Старый комментарий']);

        $response = $this->postJson('/api/integrations/external-requests/status', [
            'request_id' => $application->id,
            'status_id' => 9,
            'status' => 'Возвращена в работу',
            'comment' => 'Причина с callback.',
            'event_id' => 'evt-rtw-9',
        ], [
            'X-Integration-Token' => 'secret-token',
        ]);

        $response->assertOk()->assertJson([
            'normalized' => 'returned_to_work',
            'status_id' => 9,
            'status_code' => 'returned_to_work',
            'status' => 'Возвращена в работу',
        ]);
        $this->assertDatabaseHas('applications', [
            'id' => $application->id,
            'status' => 'returned_to_work',
            'completion_comment' => null,
            'return_to_work_reason' => 'Причина с callback.',
        ]);
    }

    public function test_status_code_returned_to_work_is_accepted(): void
    {
        config(['monitoring_requests.incoming_token' => 'secret-token']);
        $application = $this->createExternalApplication('completed');

        $this->postJson('/api/integrations/external-requests/status', [
            'request_id' => $application->id,
            'status_code' => 'returned_to_work',
            'status' => 'returned_to_work',
            'event_id' => 'evt-rtw-code',
        ], [
            'X-Integration-Token' => 'secret-token',
        ])->assertOk()->assertJsonPath('normalized', 'returned_to_work');

        $this->assertDatabaseHas('applications', [
            'id' => $application->id,
            'status' => 'returned_to_work',
        ]);
    }

    public function test_event_admin_return_to_work_is_accepted(): void
    {
        config(['monitoring_requests.incoming_token' => 'secret-token']);
        $application = $this->createExternalApplication('completed');

        $this->postJson('/api/integrations/external-requests/status', [
            'request_id' => $application->id,
            'status' => 'В работе',
            'event' => 'admin_return_to_work',
            'comment' => 'Через event в callback.',
            'event_id' => 'evt-artw',
        ], [
            'X-Integration-Token' => 'secret-token',
        ])->assertOk()->assertJsonPath('normalized', 'returned_to_work');

        $this->assertDatabaseHas('applications', [
            'id' => $application->id,
            'status' => 'returned_to_work',
            'return_to_work_reason' => 'Через event в callback.',
        ]);
    }

    public function test_duplicate_event_id_returns_already_applied_true(): void
    {
        config(['monitoring_requests.incoming_token' => 'secret-token']);
        $application = $this->createExternalApplication('at_work');
        ExternalRequestStatusEvent::query()->create([
            'request_id' => $application->id,
            'event_id' => 'evt-dup',
            'normalized_status' => 'in_progress',
        ]);

        $response = $this->postJson('/api/integrations/external-requests/status', [
            'request_id' => $application->id,
            'status' => 'in_progress',
            'login' => 'operator',
            'event_id' => 'evt-dup',
        ], [
            'X-Integration-Token' => 'secret-token',
        ]);

        $response->assertOk()->assertJson([
            'already_applied' => true,
        ]);
    }

    private function createExternalApplication(string $status): Application
    {
        $user = User::query()->create([
            'first_name' => 'Иван',
            'last_name' => 'Иванов',
            'login' => 'user_'.random_int(1000, 9999),
            'role' => false,
        ]);

        return Application::query()->create([
            'status' => $status,
            'id_devices' => null,
            'id_users' => $user->id,
            'external_source' => 'external_requests',
            'external_id' => random_int(10, 999999),
        ]);
    }
}
