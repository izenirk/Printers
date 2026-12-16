<?php

namespace Tests\Feature;

use App\Support\CsvExcelExport;
use App\Models\Cabinet;
use App\Models\Device;
use App\Models\HardwareModel;
use App\Models\Maker;
use App\Models\Supply;
use App\Models\Type;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportsCsvExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_devices_report_csv_uses_text_cells_for_inv(): void
    {
        $user = User::query()->create([
            'first_name' => 'Тест',
            'last_name' => 'Устройства',
            'login' => 'devices_report_csv_'.uniqid(),
            'role' => true,
        ]);

        $maker = Maker::query()->create(['name' => 'Xerox']);
        $type = Type::query()->create(['name' => 'МФУ', 'category' => Type::CATEGORY_DEVICE]);
        $model = HardwareModel::query()->create([
            'name' => 'Phaser 3100',
            'id_maker' => $maker->id,
            'id_type' => $type->id,
        ]);
        $cabinet = Cabinet::query()->create(['name' => '205']);
        Device::query()->create([
            'inv' => '20010134868084',
            'ip' => '10.100.2.100',
            'serial_number' => 'SN-DEV',
            'status_transfer' => 'keeping',
            'status_work' => 'on_work',
            'id_cabinet' => $cabinet->id,
            'id_model' => $model->id,
        ]);

        $response = $this->actingAs($user)->get(route('devices.report'));
        $response->assertOk();

        $content = CsvExcelExport::decodeBody($response->streamedContent());
        $this->assertStringContainsString("sep=;\r\n", $content);
        $this->assertStringContainsString('Инв. номер', $content);
        $this->assertStringContainsString("\t20010134868084", $content);
    }

    public function test_supplies_report_csv_has_sep_and_headers(): void
    {
        $user = User::query()->create([
            'first_name' => 'Тест',
            'last_name' => 'Расходники',
            'login' => 'supplies_report_csv_'.uniqid(),
            'role' => true,
        ]);

        $maker = Maker::query()->create(['name' => 'Brother']);
        $type = Type::query()->create(['name' => 'Тонер', 'category' => Type::CATEGORY_SUPPLY]);
        $model = HardwareModel::query()->create([
            'name' => 'TN-3480',
            'id_maker' => $maker->id,
            'id_type' => $type->id,
        ]);
        Supply::query()->create([
            'quanity' => 5,
            'status_transfer' => 'keeping',
            'id_model' => $model->id,
        ]);

        $response = $this->actingAs($user)->get(route('supplies.report'));
        $response->assertOk();

        $content = CsvExcelExport::decodeBody($response->streamedContent());
        $this->assertStringContainsString("sep=;\r\n", $content);
        $this->assertStringContainsString('На складе', $content);
        $this->assertStringContainsString("\tTN-3480", $content);
    }
}
