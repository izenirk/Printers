<?php

namespace Tests\Feature;

use App\Support\CsvExcelExport;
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
use Tests\TestCase;

class AnalyticsSuppliesExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_supplies_csv_export_uses_five_column_layout(): void
    {
        $user = User::query()->create([
            'first_name' => 'Тест',
            'last_name' => 'Расходники',
            'login' => 'analytics_supplies_'.uniqid(),
            'role' => true,
        ]);

        $maker = Maker::query()->create(['name' => 'Xerox']);
        $deviceType = Type::query()->create(['name' => 'МФУ', 'category' => Type::CATEGORY_DEVICE]);
        $supplyType = Type::query()->create(['name' => 'Тонер', 'category' => Type::CATEGORY_SUPPLY]);

        $deviceModel = HardwareModel::query()->create([
            'name' => 'DocuCentre SC2020',
            'id_maker' => $maker->id,
            'id_type' => $deviceType->id,
        ]);
        $supplyModel = HardwareModel::query()->create([
            'name' => '006R01693',
            'id_maker' => $maker->id,
            'id_type' => $supplyType->id,
        ]);

        $cabinet = Cabinet::query()->create(['name' => 'Каб. 201']);
        $device = Device::query()->create([
            'inv' => 'INV-SUP-01',
            'ip' => '10.100.3.50',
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
            'quanity' => 3,
            'status_transfer' => 'keeping',
            'id_model' => $supplyModel->id,
        ]);

        $application = Application::query()->create([
            'status' => 'at_work',
            'id_devices' => $device->id,
            'id_users' => $user->id,
            'external_id' => 9001,
            'external_source' => 'external_requests',
        ]);

        TransferOperation::query()->create([
            'id_supply' => $supply->id,
            'id_application' => $application->id,
            'quantity' => 1,
            'operation' => 'written_off',
            'write_off_reason' => 'Брак картриджа',
            'created_at' => now(),
        ]);

        $response = $this->actingAs($user)->get(route('analytics.supplies.export'));
        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=Windows-1251');

        $content = CsvExcelExport::decodeBody($response->streamedContent());
        $this->assertStringContainsString("sep=;\r\n", $content);
        $this->assertStringContainsString('Расходник', $content);
        $this->assertStringContainsString('Дата, проведённая операция', $content);
        $this->assertStringContainsString('Устройство', $content);
        $this->assertStringContainsString('Причина', $content);
        $this->assertStringContainsString('Количество', $content);
        $this->assertStringNotContainsString('Изменение', $content);
        $this->assertStringContainsString('006R01693', $content);
        $this->assertStringContainsString('Списан', $content);
        $this->assertStringContainsString('инв. INV-SUP-01', $content);
        $this->assertStringContainsString('Брак картриджа', $content);
        $this->assertStringContainsString('Заявка №9001', $content);
    }
}
