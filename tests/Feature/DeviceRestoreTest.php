<?php

namespace Tests\Feature;

use App\Models\Device;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\TestVeb\ScenarioTestHelpers;
use Tests\TestCase;

class DeviceRestoreTest extends TestCase
{
    use RefreshDatabase;
    use ScenarioTestHelpers;

    public function test_restore_preview_detects_conflicts_with_active_device(): void
    {
        $senior = $this->seniorUser();

        $archived = Device::query()->create([
            'inv' => 'ARCH-001',
            'serial_number' => 'SN-ARCH-001',
            'ip' => '10.100.2.171',
            'status_transfer' => 'at_work',
            'status_work' => 'on_work',
            'archived_at' => now(),
        ]);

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
            ->postJson(route('devices.restore-preview'), [
                'device_ids' => [$archived->id],
            ]);

        $response->assertSuccessful();
        $response->assertJsonPath('has_conflicts', true);
        $response->assertJsonPath('devices.0.conflicts.ip', 'Устройство с таким IP-адресом уже есть в учёте (не в архиве).');
    }

    public function test_restore_bulk_rejects_without_overrides_when_conflicts_exist(): void
    {
        $senior = $this->seniorUser();

        $archived = Device::query()->create([
            'inv' => 'ARCH-002',
            'serial_number' => 'SN-ARCH-002',
            'ip' => '10.100.2.172',
            'status_transfer' => 'at_work',
            'status_work' => 'on_work',
            'archived_at' => now(),
        ]);

        Device::query()->create([
            'inv' => 'ACTIVE-002',
            'serial_number' => 'SN-ACTIVE-002',
            'ip' => '10.100.2.172',
            'status_transfer' => 'at_work',
            'status_work' => 'on_work',
            'archived_at' => null,
        ]);

        $this->withoutMiddleware(VerifyCsrfToken::class);

        $response = $this->actingAs($senior)
            ->postJson(route('devices.restore-bulk'), [
                'device_ids' => [$archived->id],
            ]);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['restore']);
        $this->assertNotNull(Device::query()->find($archived->id)?->archived_at);
    }

    public function test_restore_bulk_with_overrides_restores_and_updates_fields(): void
    {
        $senior = $this->seniorUser();

        $archived = Device::query()->create([
            'inv' => 'ARCH-003',
            'serial_number' => 'SN-ARCH-003',
            'ip' => '10.100.2.173',
            'status_transfer' => 'at_work',
            'status_work' => 'on_work',
            'archived_at' => now(),
        ]);

        Device::query()->create([
            'inv' => 'ACTIVE-003',
            'serial_number' => 'SN-ACTIVE-003',
            'ip' => '10.100.2.173',
            'status_transfer' => 'at_work',
            'status_work' => 'on_work',
            'archived_at' => null,
        ]);

        $this->withoutMiddleware(VerifyCsrfToken::class);

        $response = $this->actingAs($senior)
            ->postJson(route('devices.restore-bulk'), [
                'device_ids' => [$archived->id],
                'overrides' => [
                    $archived->id => [
                        'inv' => 'RESTORED-003',
                        'serial_number' => 'SN-RESTORED-003',
                        'ip' => '10.100.2.199',
                    ],
                ],
            ]);

        $response->assertSuccessful();
        $this->assertDatabaseHas('devices', [
            'id' => $archived->id,
            'inv' => 'RESTORED-003',
            'serial_number' => 'SN-RESTORED-003',
            'ip' => '10.100.2.199',
            'archived_at' => null,
        ]);
    }

    public function test_restore_bulk_without_conflicts_restores_as_before(): void
    {
        $senior = $this->seniorUser();

        $archived = Device::query()->create([
            'inv' => 'ARCH-004',
            'serial_number' => 'SN-ARCH-004',
            'ip' => '10.100.2.174',
            'status_transfer' => 'at_work',
            'status_work' => 'on_work',
            'archived_at' => now(),
        ]);

        $this->withoutMiddleware(VerifyCsrfToken::class);

        $response = $this->actingAs($senior)
            ->postJson(route('devices.restore-bulk'), [
                'device_ids' => [$archived->id],
            ]);

        $response->assertSuccessful();
        $this->assertDatabaseHas('devices', [
            'id' => $archived->id,
            'archived_at' => null,
        ]);
    }
}
