<?php

namespace Tests\Feature;

use App\Models\Cabinet;
use App\Models\Device;
use App\Models\HardwareModel;
use App\Models\Maker;
use App\Models\Supply;
use App\Models\TonerReading;
use App\Models\TransferOperation;
use App\Models\Type;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AnalyticsMetricsTest extends TestCase
{
    use RefreshDatabase;

    public function test_metrics_returns_pages_delta_and_cartridge_totals(): void
    {
        $user = User::query()->create([
            'first_name' => 'Тест',
            'last_name' => 'Метрики',
            'login' => 'analytics_metrics_'.uniqid(),
            'role' => true,
        ]);

        $maker = Maker::query()->create(['name' => 'Brother']);
        $deviceType = Type::query()->create(['name' => 'Принтер', 'category' => Type::CATEGORY_DEVICE]);
        $supplyType = Type::query()->create(['name' => 'Картридж', 'category' => Type::CATEGORY_SUPPLY]);

        $deviceModel = HardwareModel::query()->create([
            'name' => 'MFC-L8690CDW',
            'id_maker' => $maker->id,
            'id_type' => $deviceType->id,
        ]);
        $supplyModel = HardwareModel::query()->create([
            'name' => 'TN-3480',
            'id_maker' => $maker->id,
            'id_type' => $supplyType->id,
        ]);

        DB::table('hardware_has_hardware')->insert([
            'id_model_device' => $deviceModel->id,
            'id_model_supplies' => $supplyModel->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cabinet = Cabinet::query()->create(['name' => 'Каб. 305']);
        $device = Device::query()->create([
            'inv' => 'INV-MET-01',
            'ip' => '10.100.3.99',
            'serial_number' => 'SN-M',
            'login' => null,
            'password' => null,
            'mac_address' => null,
            'status_transfer' => 'keeping',
            'status_work' => 'on_work',
            'id_cabinet' => $cabinet->id,
            'id_model' => $deviceModel->id,
        ]);

        $supply = Supply::query()->create([
            'quanity' => 10,
            'status_transfer' => 'keeping',
            'id_model' => $supplyModel->id,
        ]);

        $dateFrom = now()->subDays(5)->format('Y-m-d');
        $dateTo = now()->format('Y-m-d');

        TonerReading::query()->create([
            'device_id' => $device->id,
            'ip' => $device->ip,
            'model_label' => 'Brother MFC',
            'summary' => '80%',
            'pages_printed' => 10000,
            'created_at' => now()->subDays(3),
        ]);
        TonerReading::query()->create([
            'device_id' => $device->id,
            'ip' => $device->ip,
            'model_label' => 'Brother MFC',
            'summary' => '60%',
            'pages_printed' => 10450,
            'created_at' => now()->subDay(),
        ]);

        TransferOperation::query()->create([
            'id_supply' => $supply->id,
            'quantity' => 2,
            'operation' => 'at_work',
            'created_at' => now()->subDays(2),
        ]);
        TransferOperation::query()->create([
            'id_supply' => $supply->id,
            'quantity' => 1,
            'operation' => 'written_off',
            'created_at' => now()->subDay(),
        ]);
        TransferOperation::query()->create([
            'id_supply' => $supply->id,
            'quantity' => 1,
            'operation' => 'keeping',
            'created_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($user)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/analytics/metrics',
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'device_id' => $device->id,
            ])
        );

        $response->assertOk();
        $response->assertJsonPath('component', 'Analytics/Metrics');

        $pages = $response->json('props.pagesByDevice');
        $this->assertIsArray($pages);
        $this->assertCount(1, $pages);
        $this->assertSame(10000, $pages[0]['pages_start']);
        $this->assertSame(10450, $pages[0]['pages_end']);
        $this->assertSame(450, $pages[0]['pages_delta']);
        $this->assertSame('Каб. 305', $pages[0]['cabinet_name']);
        $this->assertStringContainsString('INV-MET-01', $pages[0]['device_label']);
        $this->assertStringNotContainsString('Каб. 305', $pages[0]['device_label']);

        $totals = $response->json('props.cartridgeTotals');
        $this->assertSame(2, $totals['at_work']);
        $this->assertSame(1, $totals['written_off']);
        $this->assertSame(0, $totals['disposed_of']);
        $this->assertSame(3, $totals['total']);

        $bySupply = $response->json('props.cartridgeBySupply');
        $this->assertCount(2, $bySupply);
        $this->assertStringContainsString('TN-3480', $bySupply[0]['supply_label']);
        $this->assertNotEmpty($bySupply[0]['date']);
        $this->assertArrayHasKey('application_label', $bySupply[0]);
        $this->assertSame(3, array_sum(array_column($bySupply, 'total')));
    }

    public function test_metrics_defaults_to_thirty_day_period_when_dates_omitted(): void
    {
        $user = User::query()->create([
            'first_name' => 'Тест',
            'last_name' => 'Период',
            'login' => 'analytics_metrics_period_'.uniqid(),
            'role' => true,
        ]);

        $response = $this->actingAs($user)->getJson(
            '/api/spa/bootstrap?'.http_build_query(['path' => '/analytics/metrics'])
        );

        $response->assertOk();
        $filters = $response->json('props.filters');
        $this->assertNotEmpty($filters['date_from'] ?? '');
        $this->assertNotEmpty($filters['date_to'] ?? '');
        $this->assertNotEmpty($response->json('props.dateFrom'));
        $this->assertNotEmpty($response->json('props.dateTo'));
    }

    public function test_pages_use_first_and_last_readings_with_counter_in_period(): void
    {
        $user = User::query()->create([
            'first_name' => 'Тест',
            'last_name' => 'Счётчик',
            'login' => 'analytics_metrics_pages_'.uniqid(),
            'role' => true,
        ]);

        $maker = Maker::query()->create(['name' => 'Xerox']);
        $deviceType = Type::query()->create(['name' => 'МФУ', 'category' => Type::CATEGORY_DEVICE]);
        $deviceModel = HardwareModel::query()->create([
            'name' => 'WorkCentre 3345',
            'id_maker' => $maker->id,
            'id_type' => $deviceType->id,
        ]);
        $cabinet = Cabinet::query()->create(['name' => 'Каб. 104']);
        $device = Device::query()->create([
            'inv' => 'INV-PAGES',
            'ip' => '10.100.2.152',
            'serial_number' => 'SN-P',
            'login' => null,
            'password' => null,
            'mac_address' => null,
            'status_transfer' => 'keeping',
            'status_work' => 'on_work',
            'id_cabinet' => $cabinet->id,
            'id_model' => $deviceModel->id,
        ]);

        TonerReading::query()->create([
            'device_id' => $device->id,
            'ip' => $device->ip,
            'model_label' => 'Xerox',
            'summary' => '80%',
            'pages_printed' => null,
            'created_at' => now()->subDays(10),
        ]);
        TonerReading::query()->create([
            'device_id' => $device->id,
            'ip' => $device->ip,
            'model_label' => 'Xerox',
            'summary' => '70%',
            'pages_printed' => 54000,
            'created_at' => now()->subDays(5),
        ]);
        TonerReading::query()->create([
            'device_id' => $device->id,
            'ip' => $device->ip,
            'model_label' => 'Xerox',
            'summary' => '60%',
            'pages_printed' => 54459,
            'created_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($user)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/analytics/metrics',
                'date_from' => now()->subDays(14)->format('Y-m-d'),
                'date_to' => now()->format('Y-m-d'),
                'device_id' => $device->id,
            ])
        );

        $response->assertOk();
        $pages = $response->json('props.pagesByDevice');
        $this->assertCount(1, $pages);
        $this->assertSame(54000, $pages[0]['pages_start']);
        $this->assertSame(54459, $pages[0]['pages_end']);
        $this->assertSame(459, $pages[0]['pages_delta']);
    }

    public function test_metrics_filters_by_cabinet(): void
    {
        $user = User::query()->create([
            'first_name' => 'Тест',
            'last_name' => 'Кабинет',
            'login' => 'analytics_metrics_cab_'.uniqid(),
            'role' => true,
        ]);

        $maker = Maker::query()->create(['name' => 'Xerox']);
        $deviceType = Type::query()->create(['name' => 'МФУ', 'category' => Type::CATEGORY_DEVICE]);
        $deviceModel = HardwareModel::query()->create([
            'name' => 'WorkCentre 3345',
            'id_maker' => $maker->id,
            'id_type' => $deviceType->id,
        ]);

        $cabinetA = Cabinet::query()->create(['name' => '1306']);
        $cabinetB = Cabinet::query()->create(['name' => '200']);

        $deviceA = Device::query()->create([
            'inv' => 'INV-A',
            'ip' => '10.0.0.1',
            'serial_number' => 'SN-A',
            'login' => null,
            'password' => null,
            'mac_address' => null,
            'status_transfer' => 'keeping',
            'status_work' => 'on_work',
            'id_cabinet' => $cabinetA->id,
            'id_model' => $deviceModel->id,
        ]);
        $deviceB = Device::query()->create([
            'inv' => 'INV-B',
            'ip' => '10.0.0.2',
            'serial_number' => 'SN-B',
            'login' => null,
            'password' => null,
            'mac_address' => null,
            'status_transfer' => 'keeping',
            'status_work' => 'on_work',
            'id_cabinet' => $cabinetB->id,
            'id_model' => $deviceModel->id,
        ]);

        $dateFrom = now()->subDays(7)->format('Y-m-d');
        $dateTo = now()->format('Y-m-d');

        foreach ([$deviceA, $deviceB] as $device) {
            TonerReading::query()->create([
                'device_id' => $device->id,
                'ip' => $device->ip,
                'model_label' => 'Xerox',
                'summary' => '80%',
                'pages_printed' => 1000,
                'created_at' => now()->subDays(3),
            ]);
            TonerReading::query()->create([
                'device_id' => $device->id,
                'ip' => $device->ip,
                'model_label' => 'Xerox',
                'summary' => '70%',
                'pages_printed' => 1100,
                'created_at' => now()->subDay(),
            ]);
        }

        $response = $this->actingAs($user)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/analytics/metrics',
                'date_from' => $dateFrom,
                'date_to' => $dateTo,
                'cabinet_id' => $cabinetA->id,
            ])
        );

        $response->assertOk();
        $pages = $response->json('props.pagesByDevice');
        $this->assertCount(1, $pages);
        $this->assertSame('1306', $pages[0]['cabinet_name']);
        $this->assertStringContainsString('INV-A', $pages[0]['device_label']);

        $devices = $response->json('props.devices');
        $this->assertCount(1, $devices);
        $this->assertSame($deviceA->id, $devices[0]['id']);
    }
}
