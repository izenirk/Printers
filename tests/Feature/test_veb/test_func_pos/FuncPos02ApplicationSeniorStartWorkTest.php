<?php

namespace Tests\Feature\TestVeb\TestFuncPos;

use App\Models\Application;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\TestVeb\ScenarioTestHelpers;
use Tests\TestCase;

/**
 * FUNC-POS-02: старший переводит заявку из «Новая» в «В работе».
 */
class FuncPos02ApplicationSeniorStartWorkTest extends TestCase
{
    use RefreshDatabase;
    use ScenarioTestHelpers;

    public function test_func_pos_02_senior_starts_work_on_application(): void
    {
        $senior = $this->seniorUser();
        $owner = $this->juniorUser();

        $application = Application::query()->create([
            'status' => 'new',
            'id_users' => $owner->id,
            'id_devices' => null,
            'external_source' => null,
            'external_id' => null,
        ]);

        $this->withoutMiddleware(VerifyCsrfToken::class);

        $response = $this->actingAs($senior)->put(
            route('applications.update', $application),
            ['start_work' => 1]
        );

        $response->assertRedirect(route('applications.show', $application));
        $fresh = $application->fresh();
        $this->assertSame('at_work', $fresh->status);
        $this->assertSame($senior->id, $fresh->id_users);
    }
}
