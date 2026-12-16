<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ExternalRequestStatusEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsEmployeesTest extends TestCase
{
    use RefreshDatabase;

    public function test_employees_page_returns_completed_and_duration_stats(): void
    {
        $viewer = User::query()->create([
            'first_name' => 'Аналитик',
            'last_name' => 'Тест',
            'login' => 'analytics_emp_'.uniqid(),
            'role' => true,
        ]);

        $executor = User::query()->create([
            'first_name' => 'Иван',
            'last_name' => 'Исполнитель',
            'login' => 'executor_'.uniqid(),
            'role' => false,
        ]);

        $completedAt = now()->subDays(2);

        $app1 = Application::query()->create([
            'status' => 'completed',
            'id_devices' => null,
            'id_users' => $executor->id,
            'created_at' => $completedAt->copy()->subHours(5),
            'updated_at' => $completedAt,
        ]);

        Application::query()->create([
            'status' => 'completed',
            'id_devices' => null,
            'id_users' => $executor->id,
            'created_at' => $completedAt->copy()->subDay(),
            'updated_at' => $completedAt->copy()->subHour(),
        ]);

        ExternalRequestStatusEvent::query()->create([
            'request_id' => $app1->id,
            'event_id' => 'evt-in-progress-'.$app1->id,
            'normalized_status' => 'in_progress',
            'event_time' => $completedAt->copy()->subHours(2),
        ]);

        $returnApp = Application::query()->create([
            'status' => 'at_work',
            'id_devices' => null,
            'id_users' => $executor->id,
        ]);

        ExternalRequestStatusEvent::query()->create([
            'request_id' => $returnApp->id,
            'event_id' => 'evt-return-'.$returnApp->id,
            'normalized_status' => 'returned_to_work',
            'event_time' => now()->subDay(),
        ]);

        $response = $this->actingAs($viewer)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/analytics/employees',
                'date_from' => now()->subDays(10)->format('Y-m-d'),
                'date_to' => now()->format('Y-m-d'),
            ])
        );

        $response->assertOk();
        $response->assertJsonPath('component', 'Analytics/Employees');

        $rows = $response->json('props.rows.data');
        $this->assertCount(1, $rows);
        $this->assertSame((int) $executor->id, $rows[0]['user_id']);
        $this->assertSame(2, $rows[0]['completed_count']);
        $this->assertSame(1, $rows[0]['returned_count']);
        $this->assertGreaterThanOrEqual(7200, $rows[0]['total_seconds']);
        $this->assertSame(2, $response->json('props.summary.completed_count'));
        $this->assertSame(1, $response->json('props.summary.returned_count'));
    }

    public function test_employees_filter_by_name_search(): void
    {
        $viewer = User::query()->create([
            'first_name' => 'А',
            'last_name' => 'Б',
            'login' => 'viewer_'.uniqid(),
            'role' => false,
        ]);

        $petrov = User::query()->create([
            'first_name' => 'Пётр',
            'last_name' => 'Петров',
            'login' => 'petrov_'.uniqid(),
            'role' => false,
        ]);

        $sidorov = User::query()->create([
            'first_name' => 'Сидор',
            'last_name' => 'Сидоров',
            'login' => 'sidorov_'.uniqid(),
            'role' => false,
        ]);

        foreach ([$petrov, $sidorov] as $user) {
            Application::query()->create([
                'status' => 'completed',
                'id_devices' => null,
                'id_users' => $user->id,
                'updated_at' => now()->subDay(),
            ]);
        }

        $response = $this->actingAs($viewer)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/analytics/employees',
                'date_from' => now()->subDays(7)->format('Y-m-d'),
                'date_to' => now()->format('Y-m-d'),
                'q' => 'петров',
            ])
        );

        $response->assertOk();
        $rows = $response->json('props.rows.data');
        $this->assertCount(1, $rows);
        $this->assertStringContainsString('Петров', $rows[0]['name']);
    }

    public function test_employees_filter_by_user_id(): void
    {
        $viewer = User::query()->create([
            'first_name' => 'А',
            'last_name' => 'Б',
            'login' => 'viewer2_'.uniqid(),
            'role' => false,
        ]);

        $target = User::query()->create([
            'first_name' => 'Целевой',
            'last_name' => 'Сотрудник',
            'login' => 'target_'.uniqid(),
            'role' => false,
        ]);

        $other = User::query()->create([
            'first_name' => 'Другой',
            'last_name' => 'Сотрудник',
            'login' => 'other_'.uniqid(),
            'role' => false,
        ]);

        Application::query()->create([
            'status' => 'completed',
            'id_users' => $target->id,
            'updated_at' => now()->subDay(),
        ]);
        Application::query()->create([
            'status' => 'completed',
            'id_users' => $other->id,
            'updated_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($viewer)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/analytics/employees',
                'date_from' => now()->subDays(7)->format('Y-m-d'),
                'date_to' => now()->format('Y-m-d'),
                'user_id' => $target->id,
            ])
        );

        $response->assertOk();
        $rows = $response->json('props.rows.data');
        $this->assertCount(1, $rows);
        $this->assertSame((int) $target->id, $rows[0]['user_id']);
    }
}
