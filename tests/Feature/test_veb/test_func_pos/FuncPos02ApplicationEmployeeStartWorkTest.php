<?php

namespace Tests\Feature\TestVeb\TestFuncPos;

use App\Models\Application;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\TestVeb\ScenarioTestHelpers;
use Tests\TestCase;

/**
 * FUNC-POS-02b: исполнитель переводит свою заявку из «Новая» в «В работе».
 */
class FuncPos02ApplicationEmployeeStartWorkTest extends TestCase
{
    use RefreshDatabase;
    use ScenarioTestHelpers;

    public function test_func_pos_02b_employee_starts_work_on_own_application(): void
    {
        $employee = $this->juniorUser();

        $application = Application::query()->create([
            'status' => 'new',
            'id_users' => $employee->id,
            'id_devices' => null,
            'external_source' => null,
            'external_id' => null,
        ]);

        $this->withoutMiddleware(VerifyCsrfToken::class);

        $response = $this->actingAs($employee)->put(
            route('applications.update', $application),
            ['start_work' => 1]
        );

        $response->assertRedirect(route('applications.show', $application));
        $this->assertSame('at_work', $application->fresh()->status);
    }
}
