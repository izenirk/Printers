<?php

namespace Tests\Feature\TestVeb;

use App\Models\Cabinet;
use App\Models\Device;
use App\Models\HardwareModel;
use App\Models\Maker;
use App\Models\Type;
use App\Models\User;

trait ScenarioTestHelpers
{
    protected function seniorUser(): User
    {
        return User::query()->create([
            'first_name' => 'Старший',
            'last_name' => 'Тест',
            'login' => 'senior_doc_'.uniqid(),
            'role' => true,
        ]);
    }

    protected function juniorUser(): User
    {
        return User::query()->create([
            'first_name' => 'Исполнитель',
            'last_name' => 'Тест',
            'login' => 'junior_doc_'.uniqid(),
            'role' => false,
        ]);
    }

    /**
     * @return array{0: Device}
     */
    protected function seedDeviceForMonitoring(): array
    {
        $cabinet = Cabinet::query()->create(['name' => 'Каб мониторинг']);
        $maker = Maker::query()->create(['name' => 'Brother']);
        $type = Type::query()->create(['name' => 'Принтер', 'category' => Type::CATEGORY_DEVICE]);
        $hm = HardwareModel::query()->create([
            'name' => 'HL-L2340D',
            'id_maker' => $maker->id,
            'id_type' => $type->id,
        ]);

        $device = Device::query()->create([
            'inv' => 77001,
            'ip' => '192.168.50.10',
            'serial_number' => 'MONITOR01',
            'login' => null,
            'password' => null,
            'mac_address' => null,
            'status_transfer' => 'keeping',
            'status_work' => 'on_work',
            'id_cabinet' => $cabinet->id,
            'id_model' => $hm->id,
            'archived_at' => null,
        ]);

        return [$device];
    }
}
