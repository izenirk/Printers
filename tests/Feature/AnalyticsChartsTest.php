<?php

namespace Tests\Feature;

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

class AnalyticsChartsTest extends TestCase
{
    use RefreshDatabase;

    public function test_supplies_chart_uses_compatible_supply_models_not_device_model(): void
    {
        $user = User::query()->create([
            'first_name' => 'Тест',
            'last_name' => 'Графики',
            'login' => 'analytics_charts_'.uniqid(),
            'role' => true,
        ]);

        $maker = Maker::query()->create(['name' => 'Xerox']);
        $deviceType = Type::query()->create(['name' => 'МФУ', 'category' => Type::CATEGORY_DEVICE]);
        $supplyType = Type::query()->create(['name' => 'Тонер', 'category' => Type::CATEGORY_SUPPLY]);

        $deviceModel = HardwareModel::query()->create([
            'name' => 'VersaLink C7025',
            'id_maker' => $maker->id,
            'id_type' => $deviceType->id,
        ]);
        $supplyModel = HardwareModel::query()->create([
            'name' => '006R01731',
            'id_maker' => $maker->id,
            'id_type' => $supplyType->id,
        ]);

        DB::table('hardware_has_hardware')->insert([
            'id_model_device' => $deviceModel->id,
            'id_model_supplies' => $supplyModel->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cabinet = Cabinet::query()->create(['name' => 'Каб. 1']);
        $device = Device::query()->create([
            'inv' => 'INV-001',
            'ip' => '10.0.0.10',
            'serial_number' => 'SN1',
            'login' => null,
            'password' => null,
            'mac_address' => null,
            'status_transfer' => 'keeping',
            'status_work' => 'on_work',
            'id_cabinet' => $cabinet->id,
            'id_model' => $deviceModel->id,
        ]);

        $supply = Supply::query()->create([
            'quanity' => 5,
            'status_transfer' => 'keeping',
            'id_model' => $supplyModel->id,
        ]);

        TransferOperation::query()->create([
            'id_supply' => $supply->id,
            'quantity' => 2,
            'operation' => 'at_work',
            'created_at' => now(),
        ]);

        $dateFrom = now()->subDay()->format('Y-m-d');
        $dateTo = now()->addDay()->format('Y-m-d');

        $response = $this->actingAs($user)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/analytics/charts',
                'device_id' => $device->id,
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
            ])
        );

        $response->assertOk();
        $chart = $response->json('props.suppliesChart');
        $this->assertIsArray($chart);
        $this->assertStringNotContainsString('Нет операций', (string) ($chart['subtitle'] ?? ''));
        $this->assertNotEmpty($chart['datasets'] ?? []);
        $this->assertSame('В работе', $chart['datasets'][0]['label'] ?? null);
        $this->assertContains(2, $chart['datasets'][0]['data'] ?? []);
    }
}
