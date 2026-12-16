<?php

namespace Tests\Feature;

use App\Models\Device;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DevicePasswordEncryptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_device_password_is_encrypted_at_rest_and_decrypted_on_read(): void
    {
        $device = Device::query()->create([
            'inv' => 'ENC-001',
            'serial_number' => 'SN-ENC-001',
            'password' => 'printer-secret',
            'status_transfer' => 'at_work',
            'status_work' => 'on_work',
        ]);

        $stored = DB::table('devices')->where('id', $device->id)->value('password');
        $this->assertNotSame('printer-secret', $stored);
        $this->assertNotNull($stored);

        $fresh = Device::query()->findOrFail($device->id);
        $this->assertSame('printer-secret', $fresh->password);
    }

    public function test_device_password_update_re_encrypts_value(): void
    {
        $device = Device::query()->create([
            'inv' => 'ENC-002',
            'serial_number' => 'SN-ENC-002',
            'password' => 'old-pass',
            'status_transfer' => 'at_work',
            'status_work' => 'on_work',
        ]);

        $device->update(['password' => 'new-pass']);

        $stored = DB::table('devices')->where('id', $device->id)->value('password');
        $this->assertNotSame('new-pass', $stored);
        $this->assertSame('new-pass', $device->fresh()->password);
    }
}
