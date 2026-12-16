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

class AnalyticsAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_availability_returns_forecast_values(): void
    {
        $user = User::query()->create([
            'first_name' => 'Тест',
            'last_name' => 'Обеспеченность',
            'login' => 'analytics_availability_'.uniqid(),
            'role' => true,
        ]);

        $maker = Maker::query()->create(['name' => 'Brother']);
        $supplyType = Type::query()->create(['name' => 'Картридж', 'category' => Type::CATEGORY_SUPPLY]);
        $supplyModel = HardwareModel::query()->create([
            'name' => 'TN-3480',
            'id_maker' => $maker->id,
            'id_type' => $supplyType->id,
        ]);
        $supply = Supply::query()->create([
            'quanity' => 10,
            'status_transfer' => 'keeping',
            'id_model' => $supplyModel->id,
        ]);

        TransferOperation::query()->create([
            'id_supply' => $supply->id,
            'quantity' => 3,
            'operation' => 'at_work',
            'created_at' => now()->subDays(10),
        ]);
        TransferOperation::query()->create([
            'id_supply' => $supply->id,
            'quantity' => 3,
            'operation' => 'written_off',
            'created_at' => now()->subDays(5),
        ]);

        $response = $this->actingAs($user)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/analytics/availability',
                'history_date_from' => now()->subDays(29)->format('Y-m-d'),
                'history_date_to' => now()->format('Y-m-d'),
                'forecast_months' => 1,
            ])
        );

        $response->assertOk();
        $response->assertJsonPath('component', 'Analytics/Availability');
        $row = $response->json('props.table.data.0');

        $this->assertSame(10, $row['current_balance']);
        $this->assertSame(6, $row['consumed_total']);
        $this->assertEqualsWithDelta(5.8, (float) $row['avg_monthly'], 0.2);
        $this->assertEqualsWithDelta(5.8, (float) $row['forecast_consumption'], 0.2);
        $this->assertEqualsWithDelta(4.2, (float) $row['projected_balance'], 0.2);
        $this->assertEqualsWithDelta(1.7, (float) $row['coverage_months'], 0.2);
        $this->assertSame('warning', $row['risk_level']);
        $this->assertSame('TN-3480', $row['supply_label']);
        $this->assertSame('Картридж', $row['supply_type']);

        $forecast = $response->json('props.charts.forecast');
        $this->assertNotNull($forecast);
        $this->assertSame($supply->id, $forecast['supply_id']);
        $this->assertSame('TN-3480', $forecast['supply_label']);
        $this->assertSame(10.0, (float) $forecast['current_balance']);
        $this->assertSame(['Сейчас', '1 мес.'], $forecast['labels']);
        $this->assertEqualsWithDelta(10.0, (float) $forecast['datasets'][0]['data'][0], 0.01);
        $this->assertEqualsWithDelta(4.2, (float) $forecast['datasets'][0]['data'][1], 0.2);
    }

    public function test_availability_filters_by_device(): void
    {
        $user = User::query()->create([
            'first_name' => 'Тест',
            'last_name' => 'Фильтр',
            'login' => 'analytics_availability_filter_'.uniqid(),
            'role' => true,
        ]);

        $maker = Maker::query()->create(['name' => 'Xerox']);
        $deviceType = Type::query()->create(['name' => 'Принтер', 'category' => Type::CATEGORY_DEVICE]);
        $supplyType = Type::query()->create(['name' => 'Картридж', 'category' => Type::CATEGORY_SUPPLY]);
        $deviceModelA = HardwareModel::query()->create([
            'name' => 'VersaLink A',
            'id_maker' => $maker->id,
            'id_type' => $deviceType->id,
        ]);
        $deviceModelB = HardwareModel::query()->create([
            'name' => 'VersaLink B',
            'id_maker' => $maker->id,
            'id_type' => $deviceType->id,
        ]);
        $supplyModelA = HardwareModel::query()->create([
            'name' => '006R-A',
            'id_maker' => $maker->id,
            'id_type' => $supplyType->id,
        ]);
        $supplyModelB = HardwareModel::query()->create([
            'name' => '006R-B',
            'id_maker' => $maker->id,
            'id_type' => $supplyType->id,
        ]);

        DB::table('hardware_has_hardware')->insert([
            [
                'id_model_device' => $deviceModelA->id,
                'id_model_supplies' => $supplyModelA->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id_model_device' => $deviceModelB->id,
                'id_model_supplies' => $supplyModelB->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $cabinet = Cabinet::query()->create(['name' => 'Каб. 101']);
        $deviceA = Device::query()->create([
            'inv' => 'INV-A1',
            'ip' => '10.0.0.10',
            'serial_number' => 'SN-A',
            'status_transfer' => 'keeping',
            'status_work' => 'on_work',
            'id_cabinet' => $cabinet->id,
            'id_model' => $deviceModelA->id,
        ]);
        Device::query()->create([
            'inv' => 'INV-B1',
            'ip' => '10.0.0.11',
            'serial_number' => 'SN-B',
            'status_transfer' => 'keeping',
            'status_work' => 'on_work',
            'id_cabinet' => $cabinet->id,
            'id_model' => $deviceModelB->id,
        ]);

        $supplyA = Supply::query()->create([
            'quanity' => 8,
            'status_transfer' => 'keeping',
            'id_model' => $supplyModelA->id,
        ]);
        Supply::query()->create([
            'quanity' => 9,
            'status_transfer' => 'keeping',
            'id_model' => $supplyModelB->id,
        ]);

        TransferOperation::query()->create([
            'id_supply' => $supplyA->id,
            'quantity' => 1,
            'operation' => 'at_work',
            'created_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($user)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/analytics/availability',
                'history_date_from' => now()->subDays(7)->format('Y-m-d'),
                'history_date_to' => now()->format('Y-m-d'),
                'forecast_months' => 1,
                'device_id' => $deviceA->id,
            ])
        );

        $response->assertOk();
        $rows = $response->json('props.table.data');
        $this->assertCount(1, $rows);
        $this->assertStringContainsString('006R-A', $rows[0]['supply_label']);
        $this->assertStringContainsString('INV-A1', $rows[0]['devices'][0]['label']);
    }

    public function test_availability_device_filter_ignores_consumption_on_other_devices(): void
    {
        $user = User::query()->create([
            'first_name' => 'Тест',
            'last_name' => 'ФильтрУстройств',
            'login' => 'analytics_availability_device_hist_'.uniqid(),
            'role' => true,
        ]);

        $maker = Maker::query()->create(['name' => 'Mixed']);
        $deviceType = Type::query()->create(['name' => 'Принтер', 'category' => Type::CATEGORY_DEVICE]);
        $supplyType = Type::query()->create(['name' => 'Картридж', 'category' => Type::CATEGORY_SUPPLY]);

        $deviceModelA = HardwareModel::query()->create([
            'name' => 'DocuCentre',
            'id_maker' => $maker->id,
            'id_type' => $deviceType->id,
        ]);
        $deviceModelB = HardwareModel::query()->create([
            'name' => 'HL-L5000',
            'id_maker' => $maker->id,
            'id_type' => $deviceType->id,
        ]);
        $supplyModelA = HardwareModel::query()->create([
            'name' => 'Xerox-Toner',
            'id_maker' => $maker->id,
            'id_type' => $supplyType->id,
        ]);
        $supplyModelB = HardwareModel::query()->create([
            'name' => 'Brother-Toner',
            'id_maker' => $maker->id,
            'id_type' => $supplyType->id,
        ]);

        DB::table('hardware_has_hardware')->insert([
            [
                'id_model_device' => $deviceModelA->id,
                'id_model_supplies' => $supplyModelA->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id_model_device' => $deviceModelB->id,
                'id_model_supplies' => $supplyModelB->id,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $cabinet = Cabinet::query()->create(['name' => 'Каб. 205']);
        $deviceA = Device::query()->create([
            'inv' => '101342022001',
            'ip' => '10.100.2.171',
            'serial_number' => 'SN-X',
            'status_transfer' => 'keeping',
            'status_work' => 'on_work',
            'id_cabinet' => $cabinet->id,
            'id_model' => $deviceModelA->id,
        ]);
        $deviceB = Device::query()->create([
            'inv' => 'BROTHER-INV',
            'ip' => '10.100.2.50',
            'serial_number' => 'SN-B',
            'status_transfer' => 'keeping',
            'status_work' => 'on_work',
            'id_cabinet' => $cabinet->id,
            'id_model' => $deviceModelB->id,
        ]);

        $supplyA = Supply::query()->create([
            'quanity' => 5,
            'status_transfer' => 'keeping',
            'id_model' => $supplyModelA->id,
        ]);
        $supplyB = Supply::query()->create([
            'quanity' => 3,
            'status_transfer' => 'keeping',
            'id_model' => $supplyModelB->id,
        ]);

        $applicationOnB = Application::query()->create([
            'status' => 'completed',
            'id_devices' => $deviceB->id,
        ]);
        TransferOperation::query()->create([
            'id_supply' => $supplyB->id,
            'id_application' => $applicationOnB->id,
            'quantity' => 2,
            'operation' => 'at_work',
            'created_at' => now()->subDay(),
        ]);

        $response = $this->actingAs($user)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/analytics/availability',
                'history_date_from' => now()->subDays(7)->format('Y-m-d'),
                'history_date_to' => now()->format('Y-m-d'),
                'forecast_months' => 1,
                'device_id' => $deviceA->id,
            ])
        );

        $response->assertOk();
        $rows = $response->json('props.table.data');
        $this->assertCount(1, $rows);
        $this->assertStringContainsString('Xerox-Toner', $rows[0]['supply_label']);
        $this->assertStringNotContainsString('Brother-Toner', collect($rows)->pluck('supply_label')->implode(' '));
    }

    public function test_availability_searches_by_supply_and_device_fields(): void
    {
        $user = User::query()->create([
            'first_name' => 'Тест',
            'last_name' => 'Поиск',
            'login' => 'analytics_availability_search_'.uniqid(),
            'role' => true,
        ]);

        $maker = Maker::query()->create(['name' => 'HP']);
        $deviceType = Type::query()->create(['name' => 'МФУ', 'category' => Type::CATEGORY_DEVICE]);
        $supplyType = Type::query()->create(['name' => 'Картридж', 'category' => Type::CATEGORY_SUPPLY]);
        $deviceModel = HardwareModel::query()->create([
            'name' => 'LaserJet 400',
            'id_maker' => $maker->id,
            'id_type' => $deviceType->id,
        ]);
        $supplyModel = HardwareModel::query()->create([
            'name' => 'CF280X',
            'id_maker' => $maker->id,
            'id_type' => $supplyType->id,
        ]);

        DB::table('hardware_has_hardware')->insert([
            'id_model_device' => $deviceModel->id,
            'id_model_supplies' => $supplyModel->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $cabinet = Cabinet::query()->create(['name' => 'Каб. 202']);
        Device::query()->create([
            'inv' => 'INV-HP-202',
            'ip' => '10.20.30.40',
            'serial_number' => 'SN-HP',
            'status_transfer' => 'keeping',
            'status_work' => 'on_work',
            'id_cabinet' => $cabinet->id,
            'id_model' => $deviceModel->id,
        ]);

        Supply::query()->create([
            'quanity' => 6,
            'status_transfer' => 'keeping',
            'id_model' => $supplyModel->id,
        ]);

        $bySupply = $this->actingAs($user)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/analytics/availability',
                'history_date_from' => now()->subDays(14)->format('Y-m-d'),
                'history_date_to' => now()->format('Y-m-d'),
                'forecast_months' => 1,
                'q' => 'cf280x',
            ])
        );
        $bySupply->assertOk();
        $this->assertCount(1, $bySupply->json('props.table.data'));

        $byDevice = $this->actingAs($user)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/analytics/availability',
                'history_date_from' => now()->subDays(14)->format('Y-m-d'),
                'history_date_to' => now()->format('Y-m-d'),
                'forecast_months' => 1,
                'q' => '10.20.30.40',
            ])
        );
        $byDevice->assertOk();
        $this->assertCount(1, $byDevice->json('props.table.data'));
    }

    public function test_availability_sorts_by_current_balance_desc(): void
    {
        $user = User::query()->create([
            'first_name' => 'Тест',
            'last_name' => 'Сортировка',
            'login' => 'analytics_availability_sort_'.uniqid(),
            'role' => true,
        ]);

        $maker = Maker::query()->create(['name' => 'Canon']);
        $supplyType = Type::query()->create(['name' => 'Картридж', 'category' => Type::CATEGORY_SUPPLY]);
        $lowModel = HardwareModel::query()->create([
            'name' => 'LowStock',
            'id_maker' => $maker->id,
            'id_type' => $supplyType->id,
        ]);
        $highModel = HardwareModel::query()->create([
            'name' => 'HighStock',
            'id_maker' => $maker->id,
            'id_type' => $supplyType->id,
        ]);

        Supply::query()->create([
            'quanity' => 2,
            'status_transfer' => 'keeping',
            'id_model' => $lowModel->id,
        ]);
        Supply::query()->create([
            'quanity' => 15,
            'status_transfer' => 'keeping',
            'id_model' => $highModel->id,
        ]);

        $response = $this->actingAs($user)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/analytics/availability',
                'history_date_from' => now()->subDays(14)->format('Y-m-d'),
                'history_date_to' => now()->format('Y-m-d'),
                'forecast_months' => 1,
                'sort' => 'current_balance',
                'dir' => 'desc',
            ])
        );

        $response->assertOk();
        $labels = array_column($response->json('props.table.data'), 'supply_label');
        $this->assertSame(['HighStock', 'LowStock'], $labels);
        $this->assertSame('current_balance', $response->json('props.filters.sort'));
        $this->assertSame('desc', $response->json('props.filters.dir'));
    }

    public function test_availability_filters_by_supply_type(): void
    {
        $user = User::query()->create([
            'first_name' => 'Тест',
            'last_name' => 'Тип',
            'login' => 'analytics_availability_type_'.uniqid(),
            'role' => true,
        ]);

        $maker = Maker::query()->create(['name' => 'HP']);
        $cartridgeType = Type::query()->create(['name' => 'Картридж', 'category' => Type::CATEGORY_SUPPLY]);
        $drumType = Type::query()->create(['name' => 'Барабан', 'category' => Type::CATEGORY_SUPPLY]);
        $cartridgeModel = HardwareModel::query()->create([
            'name' => 'CF280X',
            'id_maker' => $maker->id,
            'id_type' => $cartridgeType->id,
        ]);
        $drumModel = HardwareModel::query()->create([
            'name' => 'DR-280',
            'id_maker' => $maker->id,
            'id_type' => $drumType->id,
        ]);

        $cartridge = Supply::query()->create([
            'quanity' => 4,
            'status_transfer' => 'keeping',
            'id_model' => $cartridgeModel->id,
        ]);
        Supply::query()->create([
            'quanity' => 2,
            'status_transfer' => 'keeping',
            'id_model' => $drumModel->id,
        ]);

        $response = $this->actingAs($user)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/analytics/availability',
                'history_date_from' => now()->subDays(14)->format('Y-m-d'),
                'history_date_to' => now()->format('Y-m-d'),
                'forecast_months' => 1,
                'type_id' => $cartridgeType->id,
            ])
        );

        $response->assertOk();
        $data = $response->json('props.table.data');
        $this->assertCount(1, $data);
        $this->assertSame($cartridge->id, $data[0]['supply_id']);
        $this->assertSame('CF280X', $data[0]['supply_label']);
        $this->assertSame('Картридж', $data[0]['supply_type']);
    }
}
