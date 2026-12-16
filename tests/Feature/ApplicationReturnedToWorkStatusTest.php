<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApplicationReturnedToWorkStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_label_for_returned_to_work(): void
    {
        $user = User::query()->create([
            'first_name' => 'А',
            'last_name' => 'Б',
            'login' => 'rtw_label',
            'role' => false,
        ]);

        $application = Application::query()->create([
            'status' => 'returned_to_work',
            'id_devices' => null,
            'id_users' => $user->id,
            'return_to_work_reason' => 'Требуется доработка',
        ]);

        $this->assertSame('Возвращена в работу', $application->statusLabel());
        $this->assertContains('returned_to_work', Application::STATUSES);
    }

    public function test_filter_status_returns_only_returned_to_work_applications(): void
    {
        $user = User::query()->create([
            'first_name' => 'Т',
            'last_name' => 'Тест',
            'login' => 'rtw_user',
            'role' => false,
        ]);

        Application::query()->create([
            'status' => 'at_work',
            'id_devices' => null,
            'id_users' => $user->id,
        ]);
        Application::query()->create([
            'status' => 'returned_to_work',
            'id_devices' => null,
            'id_users' => $user->id,
            'return_to_work_reason' => 'Причина',
        ]);
        Application::query()->create([
            'status' => 'completed',
            'id_devices' => null,
            'id_users' => $user->id,
        ]);

        $response = $this->actingAs($user)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/applications',
                'filter_status' => 'returned_to_work',
            ])
        );

        $response->assertOk();
        $data = $response->json('props.applications.data');
        $this->assertCount(1, $data);
        $this->assertSame('returned_to_work', $data[0]['status']);
        $this->assertSame('Возвращена в работу', $data[0]['status_label']);
    }

    public function test_executor_shown_for_returned_to_work_in_list(): void
    {
        $user = User::query()->create([
            'first_name' => 'И',
            'last_name' => 'Исполнитель',
            'login' => 'rtw_exec',
            'role' => false,
        ]);

        Application::query()->create([
            'status' => 'returned_to_work',
            'id_devices' => null,
            'id_users' => $user->id,
            'return_to_work_reason' => 'Доработка',
        ]);

        $response = $this->actingAs($user)->getJson('/api/spa/bootstrap?path=/applications');

        $response->assertOk();
        $data = $response->json('props.applications.data');
        $this->assertCount(1, $data);
        $this->assertStringContainsString('Исполнитель', $data[0]['executor']);
    }
}
