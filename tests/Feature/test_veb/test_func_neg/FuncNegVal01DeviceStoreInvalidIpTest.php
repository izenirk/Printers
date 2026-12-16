<?php

namespace Tests\Feature\TestVeb\TestFuncNeg;

use App\Models\Cabinet;
use App\Models\HardwareModel;
use App\Models\Maker;
use App\Models\Type;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\TestVeb\ScenarioTestHelpers;
use Tests\TestCase;

/**
 * FUNC-NEG-VAL-01: создание устройства с неверным IPv4 — ошибка валидации поля ip.
 */
class FuncNegVal01DeviceStoreInvalidIpTest extends TestCase
{
    use RefreshDatabase;
    use ScenarioTestHelpers;

    public function test_func_neg_val_01_device_store_rejects_invalid_ipv4(): void
    {
        $senior = $this->seniorUser();
        $cabinet = Cabinet::query()->create(['name' => 'Каб 1']);
        $maker = Maker::query()->create(['name' => 'HP']);
        $type = Type::query()->create(['name' => 'Принтер', 'category' => Type::CATEGORY_DEVICE]);
        $model = HardwareModel::query()->create([
            'name' => 'M402',
            'id_maker' => $maker->id,
            'id_type' => $type->id,
        ]);

        $this->withoutMiddleware(VerifyCsrfToken::class);

        $response = $this->actingAs($senior)->from(route('devices.index'))->post(route('devices.store'), [
            'inv' => 88001,
            'ip' => '999.999.999.999',
            'serial_number' => 'SNVALID01',
            'login' => '',
            'password' => '',
            'mac_address' => '',
            'status_transfer' => 'keeping',
            'status_work' => 'on_work',
            'id_cabinet' => (string) $cabinet->id,
            'id_model' => (string) $model->id,
        ]);

        $response->assertSessionHasErrors('ip');
        $this->assertDatabaseCount('devices', 0);
    }
}
