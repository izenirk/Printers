<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\HardwareModel;
use App\Models\Maker;
use App\Models\Supply;
use App\Models\TransferOperation;
use App\Models\Type;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ApplicationUnlinkSupplyTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_can_unlink_supply_from_active_application(): void
    {
        $employee = User::query()->create([
            'first_name' => 'Исполнитель',
            'last_name' => 'Тест',
            'login' => 'app_unlink_supply_'.uniqid(),
            'role' => false,
        ]);

        $maker = Maker::query()->create(['name' => 'Brother']);
        $type = Type::query()->create(['name' => 'Тонер', 'category' => Type::CATEGORY_SUPPLY]);
        $model = HardwareModel::query()->create([
            'name' => 'TN-3480',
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
        ]);

        $this->withoutMiddleware(VerifyCsrfToken::class);

        $this->actingAs($employee)->put(route('applications.update', $application), [
            'commit_supplies' => 1,
            'items' => [
                ['id_supply' => $supply->id, 'quantity' => 2],
            ],
        ])->assertRedirect();

        $supply->refresh();
        $this->assertSame(3, (int) $supply->quanity);
        $this->assertSame('at_work', $supply->status_transfer);
        $this->assertSame(1, TransferOperation::query()->count());

        if (Schema::hasTable('applications_has_supplies')) {
            $this->assertDatabaseHas('applications_has_supplies', [
                'id_application' => $application->id,
                'id_supply' => $supply->id,
                'supplies_quanity' => 2,
            ]);
        }

        $response = $this->actingAs($employee)->put(route('applications.update', $application), [
            'unlink_supply' => 1,
            'id_supply' => $supply->id,
        ]);

        $response->assertRedirect(route('applications.show', [
            'application' => $application->id,
            'skip_external_fetch' => 1,
        ]));

        $supply->refresh();
        $this->assertSame(5, (int) $supply->quanity);
        $this->assertSame('keeping', $supply->status_transfer);
        $this->assertSame(0, TransferOperation::query()->count());

        if (Schema::hasTable('applications_has_supplies')) {
            $this->assertDatabaseMissing('applications_has_supplies', [
                'id_application' => $application->id,
                'id_supply' => $supply->id,
            ]);
        }
    }

    public function test_unlink_supply_rejected_for_completed_application(): void
    {
        $user = User::query()->create([
            'first_name' => 'Старший',
            'last_name' => 'Тест',
            'login' => 'app_unlink_completed_'.uniqid(),
            'role' => true,
        ]);

        $maker = Maker::query()->create(['name' => 'Canon']);
        $type = Type::query()->create(['name' => 'Картридж', 'category' => Type::CATEGORY_SUPPLY]);
        $model = HardwareModel::query()->create([
            'name' => 'C-EXV',
            'id_maker' => $maker->id,
            'id_type' => $type->id,
        ]);
        $supply = Supply::query()->create([
            'quanity' => 4,
            'status_transfer' => 'keeping',
            'id_model' => $model->id,
        ]);

        $application = Application::query()->create([
            'status' => 'completed',
            'id_users' => $user->id,
        ]);

        if (Schema::hasTable('applications_has_supplies')) {
            DB::table('applications_has_supplies')->insert([
                'id_application' => $application->id,
                'id_supply' => $supply->id,
                'supplies_quanity' => 1,
            ]);
        }

        $this->withoutMiddleware(VerifyCsrfToken::class);

        $this->actingAs($user)
            ->from(route('applications.show', $application))
            ->put(route('applications.update', $application), [
                'unlink_supply' => 1,
                'id_supply' => $supply->id,
            ])
            ->assertRedirect(route('applications.show', $application))
            ->assertSessionHas('error');

        $supply->refresh();
        $this->assertSame(4, (int) $supply->quanity);
    }
}
