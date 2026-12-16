<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ExternalRequestStatusOutboundTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_sends_in_progress_to_external_when_start_work(): void
    {
        [$senior, $application] = $this->makeExternalApplication('new');
        config([
            'monitoring_requests.outgoing_status_url' => 'http://external.test/api/integrations/external-requests/status',
            'monitoring_requests.outgoing_token' => 'outgoing-token',
            'monitoring_requests.outgoing_retry_times' => 1,
        ]);
        Http::fake([
            'external.test/*' => Http::response(['ok' => true], 200),
        ]);

        $this->actingAs($senior)->put(route('applications.update', $application), [
            'start_work' => 1,
        ])->assertRedirect(route('applications.show', $application));

        Http::assertSent(function ($request) use ($senior) {
            $data = $request->data();

            return $request->url() === 'http://external.test/api/integrations/external-requests/status'
                && $request->hasHeader('Authorization', 'Bearer outgoing-token')
                && $request->hasHeader('X-Integration-Token', 'outgoing-token')
                && (int) ($data['request_id'] ?? 0) > 0
                && ($data['status'] ?? null) === 'В работе'
                && ($data['status_code'] ?? null) === 'in_progress'
                && (int) ($data['status_id'] ?? 0) === 5
                && ($data['login'] ?? null) === $senior->login;
        });

        $this->assertDatabaseHas('applications', [
            'id' => $application->id,
            'status' => 'at_work',
        ]);
    }

    public function test_it_sends_completed_to_external_on_complete(): void
    {
        [$senior, $application] = $this->makeExternalApplication('at_work');
        config([
            'monitoring_requests.outgoing_status_url' => 'http://external.test/api/integrations/external-requests/status',
            'monitoring_requests.outgoing_token' => 'outgoing-token',
            'monitoring_requests.outgoing_retry_times' => 1,
        ]);
        Http::fake([
            'external.test/*' => Http::response(['ok' => true], 200),
        ]);

        $this->actingAs($senior)->put(route('applications.update', $application), [
            'complete' => 1,
        ])->assertRedirect(route('applications.index'));

        Http::assertSent(function ($request) use ($senior) {
            $data = $request->data();

            return ($data['status'] ?? null) === 'На проверке выполненой работы'
                && ($data['status_code'] ?? null) === 'on_completed_work_review'
                && (int) ($data['status_id'] ?? 0) === 7
                && ! isset($data['comment'])
                && ($data['login'] ?? null) === $senior->login;
        });
        $this->assertDatabaseHas('applications', [
            'id' => $application->id,
            'status' => 'completed',
        ]);
    }

    public function test_it_sends_completion_comment_to_external_on_complete(): void
    {
        [$senior, $application] = $this->makeExternalApplication('at_work');
        config([
            'monitoring_requests.outgoing_status_url' => 'http://external.test/api/integrations/external-requests/status',
            'monitoring_requests.outgoing_token' => 'outgoing-token',
            'monitoring_requests.outgoing_retry_times' => 1,
        ]);
        Http::fake([
            'external.test/*' => Http::response(['ok' => true], 200),
        ]);

        $this->actingAs($senior)->put(route('applications.update', $application), [
            'complete' => 1,
            'completion_comment' => 'Работа выполнена, проверьте кабинет.',
        ])->assertRedirect(route('applications.index'));

        Http::assertSent(function ($request) use ($senior) {
            $data = $request->data();

            return ($data['status'] ?? null) === 'На проверке выполненой работы'
                && ($data['status_code'] ?? null) === 'on_completed_work_review'
                && (int) ($data['status_id'] ?? 0) === 7
                && ($data['comment'] ?? null) === 'Работа выполнена, проверьте кабинет.'
                && ($data['completion_comment'] ?? null) === 'Работа выполнена, проверьте кабинет.'
                && ($data['login'] ?? null) === $senior->login;
        });
        $this->assertDatabaseHas('applications', [
            'id' => $application->id,
            'status' => 'completed',
            'completion_comment' => 'Работа выполнена, проверьте кабинет.',
        ]);
    }

    public function test_it_sends_completed_to_external_for_returned_to_work_application(): void
    {
        [$senior, $application] = $this->makeExternalApplication('returned_to_work');
        $application->update([
            'return_to_work_reason' => 'Вернули с внешней стороны',
        ]);
        config([
            'monitoring_requests.outgoing_status_url' => 'http://external.test/api/integrations/external-requests/status',
            'monitoring_requests.outgoing_token' => 'outgoing-token',
            'monitoring_requests.outgoing_retry_times' => 1,
        ]);
        Http::fake([
            'external.test/*' => Http::response(['ok' => true], 200),
        ]);

        $this->actingAs($senior)->put(route('applications.update', $application), [
            'complete' => 1,
        ])->assertRedirect(route('applications.index'));

        Http::assertSent(function ($request) {
            $data = $request->data();

            return ($data['status_code'] ?? null) === 'on_completed_work_review'
                && (int) ($data['status_id'] ?? 0) === 7;
        });
        $this->assertDatabaseHas('applications', [
            'id' => $application->id,
            'status' => 'completed',
            'return_to_work_reason' => null,
        ]);
    }

    private function makeExternalApplication(string $status): array
    {
        $executor = User::query()->create([
            'first_name' => 'Петр',
            'last_name' => 'Петров',
            'login' => 'executor_'.random_int(1000, 9999),
            'role' => false,
        ]);
        $senior = User::query()->create([
            'first_name' => 'Старший',
            'last_name' => 'Сотрудник',
            'login' => 'senior_'.random_int(1000, 9999),
            'role' => true,
        ]);
        $application = Application::query()->create([
            'status' => $status,
            'id_devices' => null,
            'id_users' => $executor->id,
            'external_source' => 'external_requests',
            'external_id' => 333,
        ]);

        return [$senior, $application];
    }
}
