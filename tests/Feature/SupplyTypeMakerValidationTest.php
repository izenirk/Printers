<?php

namespace Tests\Feature;

use App\Models\HardwareModel;
use App\Models\Maker;
use App\Models\Supply;
use App\Models\Type;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplyTypeMakerValidationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Уникальность неархивной позиции: тип + производитель + наименование модели в справочнике.
     * Две разные модели с тем же типом и производителем, но разным именем — разрешены.
     */
    public function test_cannot_store_second_supply_with_same_type_maker_and_model_name(): void
    {
        $senior = User::query()->create([
            'first_name' => 'С',
            'last_name' => 'Старший',
            'login' => 'senior_s',
            'role' => true,
        ]);

        $maker = Maker::query()->create(['name' => 'Brother']);
        $type = Type::query()->create(['name' => 'Тонер', 'category' => Type::CATEGORY_SUPPLY]);
        // Две записи справочника с одинаковой тройкой (как дубликаты моделей) — вторая позиция расходника запрещена.
        $m1 = HardwareModel::query()->create(['name' => 'TN-2320', 'id_maker' => $maker->id, 'id_type' => $type->id]);
        $m2 = HardwareModel::query()->create(['name' => 'TN-2320', 'id_maker' => $maker->id, 'id_type' => $type->id]);

        Supply::query()->create([
            'quanity' => 1,
            'status_transfer' => 'keeping',
            'id_model' => $m1->id,
        ]);

        $response = $this->actingAs($senior)->from(route('supplies.index'))->post(route('supplies.store'), [
            'quanity' => 1,
            'id_model' => $m2->id,
        ]);

        $response->assertSessionHasErrors('id_model');
    }

    public function test_can_store_second_supply_when_same_type_and_maker_but_different_model_name(): void
    {
        $senior = User::query()->create([
            'first_name' => 'С',
            'last_name' => 'Старший',
            'login' => 'senior_pair',
            'role' => true,
        ]);

        $maker = Maker::query()->create(['name' => 'Brother']);
        $type = Type::query()->create(['name' => 'Тонер', 'category' => Type::CATEGORY_SUPPLY]);
        $m1 = HardwareModel::query()->create(['name' => 'TN-2320', 'id_maker' => $maker->id, 'id_type' => $type->id]);
        $m2 = HardwareModel::query()->create(['name' => 'TN-2350', 'id_maker' => $maker->id, 'id_type' => $type->id]);

        Supply::query()->create([
            'quanity' => 1,
            'status_transfer' => 'keeping',
            'id_model' => $m1->id,
        ]);

        $response = $this->actingAs($senior)->post(route('supplies.store'), [
            'quanity' => 1,
            'id_model' => $m2->id,
        ]);

        $response->assertRedirect(route('supplies.index'));
        $this->assertDatabaseCount('supplies', 2);
    }

    public function test_can_store_supply_when_only_maker_matches_another(): void
    {
        $senior = User::query()->create([
            'first_name' => 'С',
            'last_name' => 'Старший',
            'login' => 'senior_m',
            'role' => true,
        ]);

        $maker = Maker::query()->create(['name' => 'Epson']);
        $typeA = Type::query()->create(['name' => 'Чернила', 'category' => Type::CATEGORY_SUPPLY]);
        $typeB = Type::query()->create(['name' => 'Фотобарабан', 'category' => Type::CATEGORY_SUPPLY]);
        $m1 = HardwareModel::query()->create(['name' => 'T664', 'id_maker' => $maker->id, 'id_type' => $typeA->id]);
        $m2 = HardwareModel::query()->create(['name' => 'S051', 'id_maker' => $maker->id, 'id_type' => $typeB->id]);

        Supply::query()->create([
            'quanity' => 1,
            'status_transfer' => 'keeping',
            'id_model' => $m1->id,
        ]);

        $response = $this->actingAs($senior)->post(route('supplies.store'), [
            'quanity' => 2,
            'id_model' => $m2->id,
        ]);

        $response->assertRedirect(route('supplies.index'));
        $this->assertDatabaseCount('supplies', 2);
    }
}
