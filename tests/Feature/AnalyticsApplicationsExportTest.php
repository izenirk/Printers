<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\User;
use App\Support\CsvExcelExport;
use App\Support\ExternalRequestWorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnalyticsApplicationsExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_applications_csv_export_has_excel_friendly_layout(): void
    {
        $user = User::query()->create([
            'first_name' => 'Аналитик',
            'last_name' => 'Экспорт',
            'login' => 'analytics_app_export_'.uniqid(),
            'role' => true,
        ]);

        $appDate = now()->subDays(2);

        Application::query()->create([
            'status' => 'completed',
            'external_initiator_name' => 'Иван Иванов',
            'external_inbound_snapshot' => [
                'request_layout' => ['title' => ExternalRequestWorkType::LABEL_PRINT],
            ],
            'display_date' => $appDate->toDateString(),
            'created_at' => $appDate,
        ]);

        Application::query()->create([
            'status' => 'at_work',
            'external_initiator_name' => 'Иван Иванов',
            'external_inbound_snapshot' => [
                'request_layout' => ['title' => ExternalRequestWorkType::LABEL_PRINTER_SERVICE],
            ],
            'display_date' => $appDate->copy()->subDay()->toDateString(),
            'created_at' => $appDate->copy()->subDay(),
        ]);

        $dateFrom = now()->subDays(10)->format('Y-m-d');
        $dateTo = now()->format('Y-m-d');

        $response = $this->actingAs($user)->get(route('analytics.applications.export', [
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
        ]));

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=Windows-1251');

        $content = CsvExcelExport::decodeBody($response->streamedContent());
        $this->assertStringContainsString("sep=;\r\n", $content);
        $this->assertStringNotContainsString('Период с', $content);
        $this->assertStringNotContainsString('Период по', $content);
        $this->assertStringNotContainsString('Среднее в день', $content);
        $this->assertStringNotContainsString('Инициаторов', $content);
        $this->assertStringContainsString('Инициатор', $content);
        $this->assertStringContainsString('Всего заявок', $content);
        $this->assertStringContainsString('Обслуживание принтера', $content);
        $this->assertStringContainsString('Иван Иванов', $content);
        $this->assertStringNotContainsString($dateFrom, $content);
        $this->assertStringContainsString(
            "\t".$appDate->format('d.m.Y'),
            $content
        );
    }
}
