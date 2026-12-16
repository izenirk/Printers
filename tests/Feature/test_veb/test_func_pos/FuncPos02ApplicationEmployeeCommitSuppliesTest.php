<?php

namespace Tests\Feature\TestVeb\TestFuncPos;

use App\Models\Application;
use App\Models\HardwareModel;
use App\Models\Maker;
use App\Models\Supply;
use App\Models\TransferOperation;
use App\Models\Type;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\TestVeb\ScenarioTestHelpers;
use Tests\TestCase;

/**
 * FUNC-POS-02c: исполнитель прикрепляет расходники к своей заявке.
 */
class FuncPos02ApplicationEmployeeCommitSuppliesTest extends TestCase
{
    use RefreshDatabase;
    use ScenarioTestHelpers;

    public function test_func_pos_02c_employee_commits_supplies_on_own_application(): void
    {
        $employee = $this->juniorUser();

        $maker = Maker::query()->create(['name' => 'Brother']);
        $type = Type::query()->create(['name' => 'Тонер', 'category' => Type::CATEGORY_SUPPLY]);
        $model = HardwareModel::query()->create([
            'name' => 'TN-123',
            'id_maker' => $maker->id,
            'id_type' => $type->id,
        ]);
        $supply = Supply::query()->create([
            'quanity' => 5,
            'status_transfer' => 'keeping',
            'id_model' => $model->id,
        ]);

        $application = Application::query()->create([
            'status' => 'at_work',
            'id_users' => $employee->id,
            'id_devices' => null,
            'external_source' => null,
            'external_id' => null,
        ]);

        $this->withoutMiddleware(VerifyCsrfToken::class);

        $response = $this->actingAs($employee)->put(
            route('applications.update', $application),
            [
                'commit_supplies' => 1,
                'items' => [
                    ['id_supply' => $supply->id, 'quantity' => 2],
                ],
            ]
        );

        $response->assertRedirect(route('applications.show', [
            'application' => $application->id,
            'skip_external_fetch' => 1,
        ]));

        $supply->refresh();
        $this->assertSame(3, (int) $supply->quanity);
        $this->assertSame('at_work', $supply->status_transfer);
        $this->assertSame(1, TransferOperation::query()->count());
    }
}
