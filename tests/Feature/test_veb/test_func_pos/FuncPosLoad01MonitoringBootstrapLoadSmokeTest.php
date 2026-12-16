<?php

namespace Tests\Feature\TestVeb\TestFuncPos;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\TestVeb\ScenarioTestHelpers;
use Tests\TestCase;

/**
 * FUNC-POS-LOAD-01: нагрузочный смоук — многократное чтение bootstrap «Мониторинг» без деградации статуса ответа.
 */
class FuncPosLoad01MonitoringBootstrapLoadSmokeTest extends TestCase
{
    use RefreshDatabase;
    use ScenarioTestHelpers;

    public function test_func_pos_load_01_monitoring_bootstrap_many_requests_complete_quickly(): void
    {
        $user = $this->juniorUser();
        $this->seedDeviceForMonitoring();

        $start = microtime(true);
        $iterations = 30;

        for ($i = 0; $i < $iterations; $i++) {
            $this->actingAs($user)->getJson(route('spa.bootstrap', ['path' => '/monitoring']))
                ->assertOk()
                ->assertJsonPath('component', 'Monitoring/Index');
        }

        $elapsed = microtime(true) - $start;
        $this->assertLessThan(60.0, $elapsed, 'Слишком долго для '.$iterations.' последовательных запросов мониторинга.');
    }
}
