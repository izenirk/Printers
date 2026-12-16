<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\User;
use App\Support\CsvExcelExport;
use App\Support\ExternalRequestWorkType;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AnalyticsApplicationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_applications_page_returns_initiator_aggregates(): void
    {
        $viewer = User::query()->create([
            'first_name' => 'Аналитик',
            'last_name' => 'Тест',
            'login' => 'analytics_app_'.uniqid(),
            'role' => true,
        ]);

        $appDate = now()->subDays(2);

        Application::query()->create([
            'status' => 'new',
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

        Application::query()->create([
            'status' => 'completed',
            'external_initiator_name' => 'Пётр Петров',
            'external_inbound_snapshot' => [
                'request_layout' => ['title' => ExternalRequestWorkType::LABEL_PRINT],
            ],
            'display_date' => $appDate->toDateString(),
            'created_at' => $appDate,
        ]);

        $response = $this->actingAs($viewer)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/analytics/applications',
                'date_from' => now()->subDays(10)->format('Y-m-d'),
                'date_to' => now()->format('Y-m-d'),
            ])
        );

        $response->assertOk();
        $response->assertJsonPath('component', 'Analytics/Applications');

        $rows = $response->json('props.rows.data');
        $this->assertCount(2, $rows);

        $ivanRow = collect($rows)->firstWhere('initiator', 'Иван Иванов');
        $this->assertNotNull($ivanRow);
        $this->assertSame(2, $ivanRow['total_count']);
        $this->assertSame(1, $ivanRow['print_count']);
        $this->assertSame(1, $ivanRow['service_count']);

        $this->assertSame(3, $response->json('props.summary.total_applications'));
        $this->assertSame(2, $response->json('props.summary.unique_initiators'));
        $this->assertSame(2, $response->json('props.summary.print_count'));
        $this->assertSame(1, $response->json('props.summary.service_count'));
    }

    public function test_applications_filter_by_search_and_work_type(): void
    {
        $viewer = User::query()->create([
            'first_name' => 'А',
            'last_name' => 'Б',
            'login' => 'viewer_app_'.uniqid(),
            'role' => false,
        ]);

        $appDate = now()->subDay();

        Application::query()->create([
            'status' => 'new',
            'external_initiator_name' => 'Иван Иванов',
            'external_inbound_snapshot' => [
                'request_layout' => ['title' => ExternalRequestWorkType::LABEL_PRINT],
            ],
            'display_date' => $appDate->toDateString(),
            'created_at' => $appDate,
        ]);

        Application::query()->create([
            'status' => 'new',
            'external_initiator_name' => 'Пётр Петров',
            'external_inbound_snapshot' => [
                'request_layout' => ['title' => ExternalRequestWorkType::LABEL_PRINTER_SERVICE],
            ],
            'display_date' => $appDate->toDateString(),
            'created_at' => $appDate,
        ]);

        $searchResponse = $this->actingAs($viewer)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/analytics/applications',
                'date_from' => now()->subDays(7)->format('Y-m-d'),
                'date_to' => now()->format('Y-m-d'),
                'q' => 'петров',
            ])
        );

        $searchResponse->assertOk();
        $searchRows = $searchResponse->json('props.rows.data');
        $this->assertCount(1, $searchRows);
        $this->assertSame('Пётр Петров', $searchRows[0]['initiator']);

        $workTypeResponse = $this->actingAs($viewer)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/analytics/applications',
                'date_from' => now()->subDays(7)->format('Y-m-d'),
                'date_to' => now()->format('Y-m-d'),
                'work_type' => ExternalRequestWorkType::LABEL_PRINT,
            ])
        );

        $workTypeResponse->assertOk();
        $workTypeRows = $workTypeResponse->json('props.rows.data');
        $this->assertCount(1, $workTypeRows);
        $this->assertSame('Иван Иванов', $workTypeRows[0]['initiator']);
        $this->assertSame(1, $workTypeResponse->json('props.summary.total_applications'));
    }

    public function test_applications_csv_export_has_bom_and_columns(): void
    {
        $user = User::query()->create([
            'first_name' => 'Тест',
            'last_name' => 'Экспорт',
            'login' => 'analytics_app_export_'.uniqid(),
            'role' => true,
        ]);

        $appDate = now()->subDay();

        Application::query()->create([
            'status' => 'new',
            'external_initiator_name' => 'Иван Иванов',
            'external_inbound_snapshot' => [
                'request_layout' => ['title' => ExternalRequestWorkType::LABEL_PRINT],
            ],
            'display_date' => $appDate->toDateString(),
            'created_at' => $appDate,
        ]);

        $response = $this->actingAs($user)->get(route('analytics.applications.export', [
            'date_from' => now()->subDays(7)->format('Y-m-d'),
            'date_to' => now()->format('Y-m-d'),
        ]));

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=Windows-1251');

        $content = CsvExcelExport::decodeBody($response->streamedContent());
        $this->assertStringContainsString('Инициатор', $content);
        $this->assertStringContainsString('Всего заявок', $content);
        $this->assertStringContainsString('Заявок/нед', $content);
        $this->assertStringContainsString('Иван Иванов', $content);
    }

    public function test_applications_resolves_initiator_fio_from_snapshot_and_users(): void
    {
        $viewer = User::query()->create([
            'first_name' => 'Дмитрий',
            'last_name' => 'Давыдов',
            'login' => 'davydov',
            'role' => false,
        ]);

        User::query()->create([
            'first_name' => 'Татьяна',
            'last_name' => 'Иванова',
            'login' => 'Tatyana',
            'role' => false,
        ]);

        $appDate = now()->subDay();

        Application::query()->create([
            'status' => 'new',
            'external_initiator_name' => 'davydov',
            'external_inbound_snapshot' => [
                'creator' => ['fio' => 'Давыдов Дмитрий Максимович', 'login' => 'davydov'],
            ],
            'display_date' => $appDate->toDateString(),
            'created_at' => $appDate,
        ]);

        Application::query()->create([
            'status' => 'new',
            'external_initiator_name' => 'Tatyana',
            'external_inbound_snapshot' => [
                'creator' => ['login' => 'Tatyana'],
            ],
            'display_date' => $appDate->toDateString(),
            'created_at' => $appDate,
        ]);

        $response = $this->actingAs($viewer)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/analytics/applications',
                'date_from' => now()->subDays(7)->format('Y-m-d'),
                'date_to' => now()->format('Y-m-d'),
            ])
        );

        $response->assertOk();
        $rows = $response->json('props.rows.data');
        $this->assertCount(2, $rows);

        $davydovRow = collect($rows)->firstWhere('initiator', 'Давыдов Дмитрий Максимович');
        $this->assertNotNull($davydovRow);

        $tatyanaRow = collect($rows)->firstWhere('initiator', 'Иванова Татьяна');
        $this->assertNotNull($tatyanaRow);
    }

    public function test_applications_resolves_initiator_fio_from_external_api(): void
    {
        config([
            'monitoring_requests.fetch_request_url' => 'http://external.test/requests/{id}',
            'monitoring_requests.fetch_request_token' => 'token',
        ]);

        Http::fake([
            'http://external.test/requests/801*' => Http::response([
                'request' => [
                    'creator' => ['fio' => 'Тимофеев Константин Сергеевич', 'login' => 'TimofeevKS'],
                ],
            ], 200),
            'http://external.test/requests/802*' => Http::response([
                'request' => [
                    'creator' => ['fio' => 'Мелентьева Виктория Дмитриевна', 'login' => 'MelentevaVD'],
                ],
            ], 200),
        ]);

        $viewer = User::query()->create([
            'first_name' => 'А',
            'last_name' => 'Б',
            'login' => 'viewer_api_'.uniqid(),
            'role' => false,
        ]);

        $appDate = now()->subDay();

        Application::query()->create([
            'status' => 'new',
            'external_source' => 'external_requests',
            'external_id' => 801,
            'external_initiator_name' => 'TimofeevKS',
            'external_inbound_snapshot' => [
                'creator' => ['login' => 'TimofeevKS'],
            ],
            'display_date' => $appDate->toDateString(),
            'created_at' => $appDate,
        ]);

        Application::query()->create([
            'status' => 'new',
            'external_source' => 'external_requests',
            'external_id' => 802,
            'external_initiator_name' => 'MelentevaVD',
            'display_date' => $appDate->toDateString(),
            'created_at' => $appDate,
        ]);

        $response = $this->actingAs($viewer)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/analytics/applications',
                'date_from' => now()->subDays(7)->format('Y-m-d'),
                'date_to' => now()->format('Y-m-d'),
            ])
        );

        $response->assertOk();
        $rows = $response->json('props.rows.data');
        $this->assertNotNull(collect($rows)->firstWhere('initiator', 'Тимофеев Константин Сергеевич'));
        $this->assertNotNull(collect($rows)->firstWhere('initiator', 'Мелентьева Виктория Дмитриевна'));
    }
}
