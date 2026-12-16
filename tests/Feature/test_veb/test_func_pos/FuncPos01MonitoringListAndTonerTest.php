<?php

namespace Tests\Feature\TestVeb\TestFuncPos;

use App\Services\MonitoringTonerFetchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\TestVeb\ScenarioTestHelpers;
use Tests\TestCase;

/**
 * FUNC-POS-01: мониторинг отдаёт устройство с IP; опрос тонера (мок сервиса).
 */
class FuncPos01MonitoringListAndTonerTest extends TestCase
{
    use RefreshDatabase;
    use ScenarioTestHelpers;

    public function test_func_pos_01_monitoring_lists_device_and_toner_succeeds(): void
    {
        $user = $this->juniorUser();
        [$device] = $this->seedDeviceForMonitoring();

        $page = $this->actingAs($user)->getJson(
            route('spa.bootstrap', ['path' => '/monitoring'])
        );

        $page->assertOk();
        $page->assertJsonPath('component', 'Monitoring/Index');
        $discoveries = $page->json('props.discoveries');
        $this->assertIsArray($discoveries);
        $ips = array_column($discoveries, 'ip');
        $this->assertContains(trim((string) $device->ip), $ips);

        $this->mock(MonitoringTonerFetchService::class, function ($mock) {
            $mock->shouldReceive('fetch')->once()->andReturn([
                'toner' => 'K: 50%',
                'error' => null,
                'device_errors' => [],
            ]);
        });

        $toner = $this->actingAs($user)->postJson(route('monitoring.toner'), [
            'ip' => trim((string) $device->ip),
            'model' => 'Test Brother HL',
            'username' => '',
            'password' => '',
            'community' => 'public',
        ]);

        $toner->assertOk();
        $toner->assertJsonPath('toner', 'K: 50%');
    }

    public function test_toner_refresh_bypasses_cache_and_updates_last_checked_on_failed_poll(): void
    {
        $user = $this->juniorUser();
        [$device] = $this->seedDeviceForMonitoring();

        $oldAt = now()->subDays(2);
        $device->forceFill([
            'monitoring_toner_last_ok' => ['toner' => 'K: 40%', 'device_errors' => []],
            'monitoring_toner_last_ok_at' => $oldAt,
        ])->save();

        $ip = trim((string) $device->ip);
        Cache::put("monitoring_toner_latest:{$ip}", [
            'toner' => 'K: 40%',
            'error' => null,
            'device_errors' => [],
            'checked_at' => $oldAt->format('d.m.Y H:i'),
        ], now()->addHour());

        $this->mock(MonitoringTonerFetchService::class, function ($mock) {
            $mock->shouldReceive('fetch')->once()->andReturn([
                'toner' => null,
                'error' => 'Нет сети',
                'device_errors' => [],
            ]);
        });

        $toner = $this->actingAs($user)->postJson(route('monitoring.toner'), [
            'ip' => $ip,
            'model' => 'Test Brother HL',
            'username' => '',
            'password' => '',
            'community' => 'public',
        ]);

        $toner->assertOk();
        $toner->assertJsonPath('toner', 'K: 40%');
        $device->refresh();
        $this->assertTrue($device->monitoring_toner_last_ok_at->gt($oldAt));
        $this->assertSame('K: 40%', $device->monitoring_toner_last_ok['toner']);
        $toner->assertJsonPath('checked_at', $device->monitoring_toner_last_ok_at->format('d.m.Y H:i'));
    }
}
