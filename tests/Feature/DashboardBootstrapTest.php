<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardBootstrapTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_bootstrap_includes_completed_by_user_chart_data(): void
    {
        $executor = User::query()->create([
            'first_name' => 'Иван',
            'last_name' => 'Исполнитель',
            'login' => 'exec_chart',
            'role' => false,
        ]);

        Application::query()->create([
            'status' => 'completed',
            'id_devices' => null,
            'id_users' => $executor->id,
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($executor)->getJson('/api/spa/bootstrap?path=/dashboard');

        $response->assertOk();
        $response->assertJsonPath('component', 'Dashboard');

        $rows = $response->json('props.completedByUser');
        $this->assertIsArray($rows);
        $this->assertCount(1, $rows);
        $this->assertSame('Исполнитель Иван', $rows[0]['user']);
        $this->assertSame(1, $rows[0]['count']);
        $this->assertSame(1, $response->json('props.analyticsSummary.completedCount'));
    }
}
