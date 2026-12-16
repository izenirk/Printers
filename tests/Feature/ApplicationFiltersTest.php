<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ApplicationFiltersTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_sees_all_applications_including_other_users(): void
    {
        $userA = User::query()->create([
            'first_name' => 'А',
            'last_name' => 'Исполнитель',
            'login' => 'user_a',
            'role' => false,
        ]);
        $userB = User::query()->create([
            'first_name' => 'Б',
            'last_name' => 'Другой',
            'login' => 'user_b',
            'role' => false,
        ]);

        $appA = Application::query()->create([
            'status' => 'at_work',
            'id_devices' => null,
            'id_users' => $userA->id,
        ]);
        Application::query()->create([
            'status' => 'at_work',
            'id_devices' => null,
            'id_users' => $userB->id,
        ]);

        $response = $this->actingAs($userA)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/applications',
                'search_work_type' => 'Secret',
            ])
        );

        $response->assertOk();
        $data = $response->json('props.applications.data');
        $this->assertCount(2, $data);
        $ids = collect($data)->pluck('id')->all();
        $this->assertContains($appA->id, $ids);
        $rowA = collect($data)->firstWhere('id', $appA->id);
        $this->assertSame('Внешняя заявка #'.$appA->id, $rowA['name']);
        $this->assertSame('Исполнитель А', $rowA['executor']);
    }

    public function test_initiator_from_external_api_uses_fio_field(): void
    {
        config([
            'monitoring_requests.fetch_request_url' => 'http://external.test/requests/{id}',
            'monitoring_requests.fetch_request_token' => 'token',
        ]);

        Http::fake([
            'http://external.test/requests/55*' => Http::response([
                'request' => [
                    'creator' => ['fio' => 'Иванов Иван', 'login' => 'ivanov'],
                ],
            ], 200),
        ]);

        $user = User::query()->create([
            'first_name' => 'А',
            'last_name' => 'Исполнитель',
            'login' => 'user_init',
            'role' => false,
        ]);

        Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
            'external_source' => 'external_requests',
            'external_id' => 55,
        ]);

        $response = $this->actingAs($user)->getJson('/api/spa/bootstrap?path=/applications');

        $response->assertOk();
        $data = $response->json('props.applications.data');
        $this->assertCount(1, $data);
        $this->assertSame('Иванов Иван (ivanov)', $data[0]['initiator']);
    }

    public function test_initiator_falls_back_to_stored_name_when_fetch_unavailable(): void
    {
        config([
            'monitoring_requests.fetch_request_url' => '',
            'monitoring_requests.fetch_request_token' => '',
        ]);

        $user = User::query()->create([
            'first_name' => 'А',
            'last_name' => 'Исполнитель',
            'login' => 'user_stored',
            'role' => false,
        ]);

        Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
            'external_source' => 'external_requests',
            'external_id' => 66,
            'external_initiator_name' => 'Петров Пётр (petrov)',
        ]);

        $response = $this->actingAs($user)->getJson('/api/spa/bootstrap?path=/applications');

        $response->assertOk();
        $data = $response->json('props.applications.data');
        $this->assertSame('Петров Пётр (petrov)', $data[0]['initiator']);
    }

    public function test_filter_status_returns_only_requested_status(): void
    {
        $user = User::query()->create([
            'first_name' => 'А',
            'last_name' => 'Исполнитель',
            'login' => 'user_desc',
            'role' => false,
        ]);

        Application::query()->create([
            'status' => 'at_work',
            'id_devices' => null,
            'id_users' => $user->id,
        ]);
        Application::query()->create([
            'status' => 'completed',
            'id_devices' => null,
            'id_users' => $user->id,
        ]);

        $response = $this->actingAs($user)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/applications',
                'filter_status' => 'at_work',
            ])
        );

        $response->assertOk();
        $data = $response->json('props.applications.data');
        $this->assertCount(1, $data);
        $this->assertSame('at_work', $data[0]['status']);
    }

    public function test_filter_executor_id_returns_only_matching_applications(): void
    {
        $executorA = User::query()->create([
            'first_name' => 'А',
            'last_name' => 'Первый',
            'login' => 'exec_a',
            'role' => false,
        ]);
        $executorB = User::query()->create([
            'first_name' => 'Б',
            'last_name' => 'Второй',
            'login' => 'exec_b',
            'role' => false,
        ]);

        $appA = Application::query()->create([
            'status' => 'at_work',
            'id_devices' => null,
            'id_users' => $executorA->id,
        ]);
        Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $executorB->id,
        ]);

        $response = $this->actingAs($executorA)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/applications',
                'filter_executor_id' => $executorA->id,
            ])
        );

        $response->assertOk();
        $data = $response->json('props.applications.data');
        $this->assertCount(1, $data);
        $this->assertSame($appA->id, $data[0]['id']);
        $this->assertSame('Первый А', $data[0]['executor']);
    }

    public function test_filter_initiator_returns_only_matching_applications(): void
    {
        config([
            'monitoring_requests.fetch_request_url' => 'http://external.test/requests/{id}',
            'monitoring_requests.fetch_request_token' => 'token',
        ]);

        Http::fake([
            'http://external.test/requests/701*' => Http::response([
                'request' => [
                    'creator' => ['fio' => 'Давыдов Дмитрий Максимович', 'login' => 'davydov'],
                ],
            ], 200),
            'http://external.test/requests/702*' => Http::response([
                'request' => [
                    'creator' => ['fio' => 'Сидоров Сидор', 'login' => 'sidorov'],
                ],
            ], 200),
        ]);

        $user = User::query()->create([
            'first_name' => 'А',
            'last_name' => 'Исполнитель',
            'login' => 'user_init_filter',
            'role' => false,
        ]);

        $appMatch = Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
            'external_source' => 'external_requests',
            'external_id' => 701,
            'external_initiator_name' => 'davydov',
        ]);
        Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
            'external_source' => 'external_requests',
            'external_id' => 702,
            'external_initiator_name' => 'sidorov',
        ]);

        $response = $this->actingAs($user)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/applications',
                'filter_initiator' => 'Давыдов Дмитрий Максимович (davydov)',
            ])
        );

        $response->assertOk();
        $data = $response->json('props.applications.data');
        $this->assertCount(1, $data);
        $this->assertSame($appMatch->id, $data[0]['id']);
        $this->assertSame('Давыдов Дмитрий Максимович (davydov)', $data[0]['initiator']);

        $options = $response->json('props.initiatorOptions');
        $this->assertContains(
            ['value' => 'Давыдов Дмитрий Максимович (davydov)', 'label' => 'Давыдов Дмитрий Максимович (davydov)'],
            $options,
        );
    }

    public function test_filter_cabinet_id_returns_only_matching_applications(): void
    {
        config([
            'monitoring_requests.fetch_request_url' => 'http://external.test/requests/{id}',
            'monitoring_requests.fetch_request_token' => 'token',
        ]);

        Http::fake([
            'http://external.test/requests/803*' => Http::response([
                'request_layout' => [
                    'cabinet' => [['name' => '206']],
                ],
            ], 200),
        ]);

        $user = User::query()->create([
            'first_name' => 'А',
            'last_name' => 'Исполнитель',
            'login' => 'user_cab_filter',
            'role' => false,
        ]);

        $maker = \App\Models\Maker::query()->create(['name' => 'HP']);
        $deviceType = \App\Models\Type::query()->create(['name' => 'Принтер', 'category' => \App\Models\Type::CATEGORY_DEVICE]);
        $deviceModel = \App\Models\HardwareModel::query()->create([
            'name' => 'LaserJet',
            'id_maker' => $maker->id,
            'id_type' => $deviceType->id,
        ]);
        $cabinet205 = \App\Models\Cabinet::query()->create(['name' => '205']);
        $cabinet206 = \App\Models\Cabinet::query()->create(['name' => '206']);
        $device205 = \App\Models\Device::query()->create([
            'inv' => 'INV-205',
            'ip' => '10.0.0.205',
            'serial_number' => 'SN205',
            'status_transfer' => 'keeping',
            'status_work' => 'on_work',
            'id_cabinet' => $cabinet205->id,
            'id_model' => $deviceModel->id,
        ]);
        \App\Models\Device::query()->create([
            'inv' => 'INV-206',
            'ip' => '10.0.0.206',
            'serial_number' => 'SN206',
            'status_transfer' => 'keeping',
            'status_work' => 'on_work',
            'id_cabinet' => $cabinet206->id,
            'id_model' => $deviceModel->id,
        ]);

        $app205 = Application::query()->create([
            'status' => 'at_work',
            'id_devices' => $device205->id,
            'id_users' => $user->id,
            'external_source' => 'external_requests',
            'external_id' => 801,
        ]);
        Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
            'external_source' => 'external_requests',
            'external_id' => 802,
            'external_inbound_snapshot' => [
                'request_layout' => [
                    'cabinet' => ['name' => '205'],
                ],
            ],
        ]);
        Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
            'external_source' => 'external_requests',
            'external_id' => 803,
            'external_inbound_snapshot' => [
                'request_layout' => [
                    'cabinet' => ['name' => '206'],
                ],
            ],
        ]);

        $response = $this->actingAs($user)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/applications',
                'filter_cabinet_id' => $cabinet205->id,
            ])
        );

        $response->assertOk();
        $data = $response->json('props.applications.data');
        $this->assertCount(2, $data);
        $ids = array_column($data, 'id');
        $this->assertContains($app205->id, $ids);
    }

    public function test_filter_cabinet_id_matches_cabinet_from_external_api(): void
    {
        config([
            'monitoring_requests.fetch_request_url' => 'http://external.test/requests/{id}',
            'monitoring_requests.fetch_request_token' => 'token',
        ]);

        Http::fake([
            'http://external.test/requests/901*' => Http::response([
                'request_layout' => [
                    'cabinet' => [['name' => '122к']],
                ],
            ], 200),
        ]);

        $user = User::query()->create([
            'first_name' => 'А',
            'last_name' => 'Исполнитель',
            'login' => 'user_cab_api_filter',
            'role' => false,
        ]);

        $cabinet122 = \App\Models\Cabinet::query()->create(['name' => '122к']);
        \App\Models\Cabinet::query()->create(['name' => '209']);

        $app122 = Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
            'external_source' => 'external_requests',
            'external_id' => 901,
        ]);
        Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
            'external_source' => 'external_requests',
            'external_id' => 902,
            'external_inbound_snapshot' => [
                'request_layout' => [
                    'cabinet' => ['name' => '209'],
                ],
            ],
        ]);

        $response = $this->actingAs($user)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/applications',
                'filter_cabinet_id' => $cabinet122->id,
            ])
        );

        $response->assertOk();
        $data = $response->json('props.applications.data');
        $this->assertCount(1, $data);
        $this->assertSame($app122->id, $data[0]['id']);
        $this->assertSame('122к', $data[0]['cabinet']);
    }

    public function test_list_shows_display_date_from_inbound_snapshot(): void
    {
        $user = User::query()->create([
            'first_name' => 'А',
            'last_name' => 'Сотрудник',
            'login' => 'display_date_user',
            'role' => false,
        ]);

        $application = Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
            'external_source' => 'external_requests',
            'external_id' => 12001,
            'display_date' => '2026-05-28',
            'external_inbound_snapshot' => [
                'display_date' => '2026-05-28T00:00:00+00:00',
            ],
        ]);
        $application->forceFill(['created_at' => '2026-05-30 12:00:00'])->save();

        $response = $this->actingAs($user)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/applications',
            ])
        );

        $response->assertOk();
        $row = collect($response->json('props.applications.data'))
            ->firstWhere('id', $application->id);
        $this->assertNotNull($row);
        $this->assertSame('28.05.2026', $row['date']);
    }

    public function test_date_filter_uses_display_date_not_created_at(): void
    {
        $user = User::query()->create([
            'first_name' => 'А',
            'last_name' => 'Сотрудник',
            'login' => 'date_filter_user',
            'role' => false,
        ]);

        $inRange = Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
            'display_date' => '2026-05-28',
        ]);
        $inRange->forceFill(['created_at' => '2026-05-30 12:00:00'])->save();

        $outOfRange = Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
            'display_date' => '2026-04-15',
        ]);
        $outOfRange->forceFill(['created_at' => '2026-05-30 12:00:00'])->save();

        $response = $this->actingAs($user)->getJson(
            '/api/spa/bootstrap?'.http_build_query([
                'path' => '/applications',
                'filter_date_from' => '2026-05-28',
                'filter_date_to' => '2026-05-28',
            ])
        );

        $response->assertOk();
        $ids = collect($response->json('props.applications.data'))->pluck('id')->all();
        $this->assertContains($inRange->id, $ids);
        $this->assertNotContains($outOfRange->id, $ids);
    }
}
