<?php

namespace Tests\Feature;

use App\Models\Device;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\TestVeb\ScenarioTestHelpers;
use Tests\TestCase;

class DeviceStoreReusesArchivedIpTest extends TestCase
{
    use RefreshDatabase;
    use ScenarioTestHelpers;

    public function test_store_allows_same_ip_when_previous_device_is_archived(): void
    {
        $senior = $this->seniorUser();

        Device::query()->create([
            'inv' => 'ARCH-001',
            'serial_number' => 'SN-ARCH-001',
            'ip' => '10.100.2.171',
            'status_transfer' => 'at_work',
            'status_work' => 'on_work',
            'archived_at' => now(),
        ]);

        $this->withoutMiddleware(VerifyCsrfToken::class);

        $response = $this->actingAs($senior)
            ->postJson(route('devices.store'), [
                'inv' => 'NEW-001',
                'serial_number' => 'SN-NEW-001',
                'ip' => '10.100.2.171',
                'login' => 'admin',
                'password' => '55555',
                'mac_address' => '',
                'status_transfer' => 'at_work',
                'status_work' => 'on_work',
                'id_cabinet' => null,
                'id_model' => null,
            ]);

        $response->assertSuccessful();
        $response->assertJsonPath('redirect', url(route('devices.index')));
        $this->assertDatabaseHas('devices', [
            'inv' => 'NEW-001',
            'ip' => '10.100.2.171',
            'archived_at' => null,
        ]);
        $this->assertDatabaseCount('devices', 2);
    }

    public function test_store_rejects_same_ip_when_active_device_exists(): void
    {
        $senior = $this->seniorUser();

        Device::query()->create([
            'inv' => 'ACTIVE-001',
            'serial_number' => 'SN-ACTIVE-001',
            'ip' => '10.100.2.171',
            'status_transfer' => 'at_work',
            'status_work' => 'on_work',
            'archived_at' => null,
        ]);

        $this->withoutMiddleware(VerifyCsrfToken::class);

        $response = $this->actingAs($senior)
            ->postJson(route('devices.store'), [
                'inv' => 'NEW-002',
                'serial_number' => 'SN-NEW-002',
                'ip' => '10.100.2.171',
                'mac_address' => '',
                'status_transfer' => 'at_work',
                'status_work' => 'on_work',
            ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['ip']);
        $this->assertDatabaseCount('devices', 1);
    }
}
