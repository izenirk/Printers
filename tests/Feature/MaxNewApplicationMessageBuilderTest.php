<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\User;
use App\Services\Max\NewApplicationMessageBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MaxNewApplicationMessageBuilderTest extends TestCase
{
    use RefreshDatabase;

    public function test_build_includes_summary_without_button(): void
    {
        config([
            'monitoring_requests.fetch_request_url' => 'http://external.test/requests/{id}',
            'monitoring_requests.fetch_request_token' => 'token',
        ]);

        Http::fake([
            'http://external.test/requests/93*' => Http::response([
                'request' => [
                    'creator' => ['fio' => 'Иванов Иван', 'login' => 'ivanov'],
                    'request_layout' => [
                        'title' => 'Печать',
                        'category' => 'орг. техника',
                        'cabinet' => [
                            ['name' => '214'],
                            ['name' => '215'],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $user = User::query()->create([
            'first_name' => 'X',
            'last_name' => 'Y',
            'login' => 'xy',
            'role' => false,
        ]);

        $application = Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
            'external_source' => 'external_requests',
            'external_id' => 93,
        ]);

        $message = app(NewApplicationMessageBuilder::class)->build($application);

        $this->assertArrayNotHasKey('attachments', $message);
        $this->assertStringContainsString('Инициатор:', $message['text']);
        $this->assertStringContainsString('Кабинет: 214, 215', $message['text']);
        $this->assertStringContainsString('Тип работ: Печать на принтере', $message['text']);
        $this->assertStringNotContainsString('Открыть заявку', $message['text']);
        $this->assertStringNotContainsString('Исполнитель:', $message['text']);
    }

    public function test_work_type_printer_from_category(): void
    {
        config([
            'monitoring_requests.fetch_request_url' => 'http://external.test/requests/{id}',
            'monitoring_requests.fetch_request_token' => 'token',
        ]);

        Http::fake([
            'http://external.test/requests/1*' => Http::response([
                'request_layout' => [
                    'title' => 'Ремонт',
                    'category' => 'Оргтехника',
                    'cabinet' => ['name' => '101'],
                ],
            ], 200),
        ]);

        $user = User::query()->create([
            'first_name' => 'A',
            'last_name' => 'B',
            'login' => 'ab',
            'role' => false,
        ]);

        $application = Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
            'external_source' => 'external_requests',
            'external_id' => 1,
        ]);

        $text = app(NewApplicationMessageBuilder::class)->build($application)['text'];

        $this->assertStringContainsString('Тип работ: Обслуживание принтера', $text);
    }

    public function test_build_uses_inbound_snapshot_when_api_fetch_fails(): void
    {
        config([
            'monitoring_requests.fetch_request_url' => 'http://external.test/requests/{id}',
            'monitoring_requests.fetch_request_token' => 'token',
        ]);

        Http::fake([
            'http://external.test/requests/98*' => Http::response([], 404),
        ]);

        $user = User::query()->create([
            'first_name' => 'X',
            'last_name' => 'Y',
            'login' => 'xy',
            'role' => false,
        ]);

        $application = Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
            'external_source' => 'external_requests',
            'external_id' => 98,
            'external_initiator_name' => 'jaba',
            'external_inbound_snapshot' => [
                'creator' => ['fio' => 'Давыдов Дмитрий Максимович'],
                'request_layout' => [
                    'title' => 'Принтер',
                    'category' => 'Оргтехника',
                    'cabinet' => ['name' => '206'],
                ],
            ],
        ]);

        $text = app(NewApplicationMessageBuilder::class)->build($application)['text'];

        $this->assertStringContainsString('Инициатор: Давыдов Дмитрий Максимович', $text);
        $this->assertStringContainsString('Кабинет: 206', $text);
        $this->assertStringContainsString('Тип работ: Обслуживание принтера', $text);
        $this->assertStringNotContainsString('Инициатор: jaba', $text);
    }

    public function test_merge_keeps_snapshot_layout_when_api_returns_empty_layout(): void
    {
        config([
            'monitoring_requests.fetch_request_url' => 'http://external.test/requests/{id}',
            'monitoring_requests.fetch_request_token' => 'token',
        ]);

        Http::fake([
            'http://external.test/requests/99*' => Http::response([
                'request' => [
                    'request_layout' => [],
                    'creator' => ['login' => 'executor'],
                ],
            ], 200),
        ]);

        $user = User::query()->create([
            'first_name' => 'Exec',
            'last_name' => 'User',
            'login' => 'jaba',
            'role' => false,
        ]);

        $application = Application::withoutEvents(fn () => Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
            'external_source' => 'external_requests',
            'external_id' => 99,
            'external_initiator_name' => 'Давыдов Дмитрий Максимович',
            'external_inbound_snapshot' => [
                'creator' => ['fio' => 'Давыдов Дмитрий Максимович'],
                'request_layout' => [
                    'title' => 'Принтер',
                    'category' => 'Оргтехника',
                    'cabinet' => ['name' => '206'],
                ],
            ],
        ]));

        $text = app(NewApplicationMessageBuilder::class)->build($application)['text'];

        $this->assertStringContainsString('Инициатор: Давыдов Дмитрий Максимович', $text);
        $this->assertStringContainsString('Кабинет: 206', $text);
        $this->assertStringContainsString('Тип работ: Обслуживание принтера', $text);
        $this->assertStringNotContainsString('Инициатор: jaba', $text);
    }

    public function test_cabinet_and_work_type_from_data_map(): void
    {
        config([
            'monitoring_requests.fetch_request_url' => '',
            'monitoring_requests.fetch_request_token' => '',
        ]);
        Http::fake();

        $user = User::query()->create([
            'first_name' => 'X',
            'last_name' => 'Y',
            'login' => 'xy',
            'role' => false,
        ]);

        $application = Application::withoutEvents(fn () => Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
            'external_source' => 'external_requests',
            'external_id' => 55,
            'external_inbound_snapshot' => [
                'data' => [
                    'Кабинет' => '206',
                    'Тип работ' => 'Принтер',
                ],
            ],
        ]));

        $text = app(NewApplicationMessageBuilder::class)->build($application)['text'];

        $this->assertStringContainsString('Кабинет: 206', $text);
        $this->assertStringContainsString('Тип работ: Обслуживание принтера', $text);
    }

    public function test_new_canonical_work_type_labels_from_title(): void
    {
        config([
            'monitoring_requests.fetch_request_url' => '',
            'monitoring_requests.fetch_request_token' => '',
        ]);
        Http::fake();

        $user = User::query()->create([
            'first_name' => 'X',
            'last_name' => 'Y',
            'login' => 'xy2',
            'role' => false,
        ]);

        $application = Application::withoutEvents(fn () => Application::query()->create([
            'status' => 'new',
            'id_devices' => null,
            'id_users' => $user->id,
            'external_source' => 'external_requests',
            'external_id' => 56,
            'external_inbound_snapshot' => [
                'request_layout' => [
                    'title' => 'Печать на принтере',
                    'cabinet' => ['name' => '101'],
                ],
            ],
        ]));

        $text = app(NewApplicationMessageBuilder::class)->build($application)['text'];

        $this->assertStringContainsString('Тип работ: Печать на принтере', $text);
    }
}
