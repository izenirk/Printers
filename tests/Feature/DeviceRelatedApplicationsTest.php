<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Cabinet;
use App\Models\Device;
use App\Models\HardwareModel;
use App\Models\Maker;
use App\Models\Supply;
use App\Models\TransferOperation;
use App\Models\Type;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeviceRelatedApplicationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_compatible_supplies_endpoint_returns_applications_by_inv_in_snapshot(): void
    {
        $user = User::query()->create([
            'first_name' => 'Тест',
            'last_name' => 'Устройства',
            'login' => 'device_apps_'.uniqid(),
            'role' => true,
        ]);

        $maker = Maker::query()->create(['name' => 'Brother']);
        $deviceType = Type::query()->create(['name' => 'МФУ', 'category' => Type::CATEGORY_DEVICE]);
        $deviceModel = HardwareModel::query()->create([
            'name' => 'MFC-5700DN',
            'id_maker' => $maker->id,
            'id_type' => $deviceType->id,
        ]);

        $cabinet = Cabinet::query()->create(['name' => 'Каб. 1']);
        $device = Device::query()->create([
            'inv' => '20010134000102',
            'ip' => '10.0.0.20',
            'serial_number' => 'SN-DEV',
            'login' => null,
            'password' => null,
            'mac_address' => null,
            'status_transfer' => 'keeping',
            'status_work' => 'on_work',
            'id_cabinet' => $cabinet->id,
            'id_model' => $deviceModel->id,
        ]);

        Application::query()->create([
            'status' => 'at_work',
            'id_devices' => null,
            'id_users' => $user->id,
            'external_source' => 'external_requests',
            'external_id' => 501,
            'external_inbound_snapshot' => [
                'data' => ['Комментарий' => 'Принтер инв. 20010134000102 не печатает'],
            ],
        ]);

        $response = $this->actingAs($user)->getJson(
            route('devices.compatible-supplies', ['device' => $device->id])
        );

        $response->assertOk();
        $history = $response->json('applications_history');
        $this->assertIsArray($history);
        $this->assertCount(1, $history);
        $this->assertSame(501, $history[0]['external_id']);
    }

    public function test_inbound_webhook_auto_links_device_when_inv_is_unique_in_payload(): void
    {
        $executor = User::query()->create([
            'first_name' => 'Исп',
            'last_name' => 'Тест',
            'login' => 'exec_inv_link_'.uniqid(),
            'role' => false,
        ]);

        config(['monitoring_requests.requests_incoming_token' => 'ext-token']);

        $maker = Maker::query()->create(['name' => 'Brother']);
        $deviceType = Type::query()->create(['name' => 'МФУ', 'category' => Type::CATEGORY_DEVICE]);
        $deviceModel = HardwareModel::query()->create([
            'name' => 'MFC-5700DN',
            'id_maker' => $maker->id,
            'id_type' => $deviceType->id,
        ]);
        $cabinet = Cabinet::query()->create(['name' => 'Каб. 1']);
        $device = Device::query()->create([
            'inv' => '20010134000102',
            'ip' => '10.0.0.21',
            'serial_number' => 'SN2',
            'login' => null,
            'password' => null,
            'mac_address' => null,
            'status_transfer' => 'keeping',
            'status_work' => 'on_work',
            'id_cabinet' => $cabinet->id,
            'id_model' => $deviceModel->id,
        ]);

        $this->postJson('/api/integrations/external-requests', [
            'request_id' => 902,
            'status' => 'Согласована',
            'data' => ['Описание' => 'Инв. 20010134000102 — замена тонера'],
            'user_assigner' => ['login' => $executor->login],
        ], [
            'Authorization' => 'Bearer ext-token',
        ])->assertStatus(201);

        $this->assertDatabaseHas('applications', [
            'external_id' => 902,
            'id_devices' => $device->id,
        ]);
    }

    public function test_related_applications_include_transfer_operations_on_compatible_supplies(): void
    {
        $user = User::query()->create([
            'first_name' => 'Тест',
            'last_name' => 'Операции',
            'login' => 'device_ops_'.uniqid(),
            'role' => true,
        ]);

        $maker = Maker::query()->create(['name' => 'Brother']);
        $deviceType = Type::query()->create(['name' => 'МФУ', 'category' => Type::CATEGORY_DEVICE]);
        $supplyType = Type::query()->create(['name' => 'Тонер', 'category' => Type::CATEGORY_SUPPLY]);
        $deviceModel = HardwareModel::query()->create([
            'name' => 'MFC-5700DN',
            'id_maker' => $maker->id,
            'id_type' => $deviceType->id,
        ]);
        $supplyModel = HardwareModel::query()->create([
            'name' => 'TN-2320',
            'id_maker' => $maker->id,
            'id_type' => $supplyType->id,
        ]);
        DB::table('hardware_has_hardware')->insert([
            'id_model_device' => $deviceModel->id,
            'id_model_supplies' => $supplyModel->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cabinet = Cabinet::query()->create(['name' => 'Каб. 2']);
        $device = Device::query()->create([
            'inv' => 'INV-OPS-1',
            'ip' => '10.0.0.22',
            'serial_number' => 'SN3',
            'login' => null,
            'password' => null,
            'mac_address' => null,
            'status_transfer' => 'keeping',
            'status_work' => 'on_work',
            'id_cabinet' => $cabinet->id,
            'id_model' => $deviceModel->id,
        ]);

        $supply = Supply::query()->create([
            'quanity' => 3,
            'status_transfer' => 'keeping',
            'id_model' => $supplyModel->id,
        ]);

        $application = Application::query()->create([
            'status' => 'at_work',
            'id_devices' => null,
            'id_users' => $user->id,
        ]);

        TransferOperation::query()->create([
            'id_supply' => $supply->id,
            'id_application' => $application->id,
            'quantity' => 1,
            'operation' => 'at_work',
        ]);

        $response = $this->actingAs($user)->getJson(
            route('devices.compatible-supplies', ['device' => $device->id])
        );

        $response->assertOk();
        $ids = collect($response->json('applications_history'))->pluck('id')->all();
        $this->assertContains($application->id, $ids);
    }
}
