<?php

namespace Tests\Feature;

use App\Support\CsvExcelExport;
use App\Models\Cabinet;
use App\Models\Device;
use App\Models\HardwareModel;
use App\Models\Maker;
use App\Models\TonerReading;
use App\Models\Type;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsTonerExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_toner_csv_export_has_excel_friendly_columns(): void
    {
        $user = User::query()->create([
            'first_name' => 'Тест',
            'last_name' => 'Аналитика',
            'login' => 'analytics_toner_'.uniqid(),
            'role' => true,
        ]);

        $cabinet = Cabinet::query()->create(['name' => 'Каб. 101']);
        $maker = Maker::query()->create(['name' => 'Brother']);
        $type = Type::query()->create(['name' => 'Принтер', 'category' => Type::CATEGORY_DEVICE]);
        $hm = HardwareModel::query()->create([
            'name' => 'MFC-6710DW',
            'id_maker' => $maker->id,
            'id_type' => $type->id,
        ]);
        $device = Device::query()->create([
            'inv' => '20010134868084',
            'ip' => '10.100.2.210',
            'serial_number' => 'SN1',
            'login' => null,
            'password' => null,
            'mac_address' => null,
            'status_transfer' => 'keeping',
            'status_work' => 'on_work',
            'id_cabinet' => $cabinet->id,
            'id_model' => $hm->id,
        ]);

        $reading = TonerReading::query()->create([
            'device_id' => $device->id,
            'ip' => $device->ip,
            'model_label' => 'Brother MFC-6710DW',
            'summary' => '100%',
            'pages_printed' => 128450,
            'levels' => [
                'toner' => '100%',
                'error' => null,
                'device_errors' => [
                    ['code' => 'web_status', 'description' => 'Предупреждение безопасности'],
                ],
                'pages_printed' => 128450,
            ],
        ]);

        $response = $this->actingAs($user)->get(route('analytics.toner.export'));
        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=Windows-1251');

        $content = CsvExcelExport::decodeBody($response->streamedContent());
        $this->assertStringContainsString("sep=;\r\n", $content);
        $this->assertStringContainsString('Дата и время', $content);
        $this->assertStringContainsString('Инв. номер', $content);
        $this->assertStringContainsString('IP-адрес', $content);
        $this->assertStringContainsString('Ошибка опроса', $content);
        $this->assertStringContainsString('Предупреждения', $content);
        $this->assertStringContainsString('Напечатано, стр.', $content);
        $this->assertStringContainsString('128450', $content);
        $this->assertStringNotContainsString('{"toner"', $content);
        $this->assertStringContainsString("\t20010134868084", $content);
        $this->assertStringContainsString('10.100.2.210', $content);
        $this->assertStringContainsString('100%', $content);
        $this->assertStringContainsString('Предупреждение безопасности', $content);
        $this->assertStringContainsString(
            $reading->created_at->format('d.m.Y H:i'),
            $content
        );
    }

    public function test_toner_pdf_export_returns_pdf(): void
    {
        $user = User::query()->create([
            'first_name' => 'Тест',
            'last_name' => 'PDF',
            'login' => 'analytics_toner_pdf_'.uniqid(),
            'role' => false,
        ]);

        TonerReading::query()->create([
            'device_id' => null,
            'ip' => '10.0.0.1',
            'model_label' => 'Test',
            'summary' => '50%',
            'levels' => null,
        ]);

        $response = $this->actingAs($user)->get(route('analytics.toner.export', ['format' => 'pdf']));
        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
    }
}
