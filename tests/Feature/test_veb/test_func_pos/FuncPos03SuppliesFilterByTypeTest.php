<?php

namespace Tests\Feature\TestVeb\TestFuncPos;

use App\Models\HardwareModel;
use App\Models\Maker;
use App\Models\Supply;
use App\Models\Type;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\TestVeb\ScenarioTestHelpers;
use Tests\TestCase;

/**
 * FUNC-POS-03: фильтр расходников по типу оставляет только связанные записи.
 */
class FuncPos03SuppliesFilterByTypeTest extends TestCase
{
    use RefreshDatabase;
    use ScenarioTestHelpers;

    public function test_func_pos_03_supplies_filter_by_type_returns_matching_rows_only(): void
    {
        $user = $this->juniorUser();

        $makerA = Maker::query()->create(['name' => 'MkrA']);
        $makerB = Maker::query()->create(['name' => 'MkrB']);
        $typeToner = Type::query()->create(['name' => 'Тонер', 'category' => Type::CATEGORY_SUPPLY]);
        $typeDrum = Type::query()->create(['name' => 'Барабан', 'category' => Type::CATEGORY_SUPPLY]);

        $modelToner = HardwareModel::query()->create([
            'name' => 'TN-A1',
            'id_maker' => $makerA->id,
            'id_type' => $typeToner->id,
        ]);
        $modelDrum = HardwareModel::query()->create([
            'name' => 'DR-B1',
            'id_maker' => $makerB->id,
            'id_type' => $typeDrum->id,
        ]);

        Supply::query()->create([
            'quanity' => 1,
            'status_transfer' => 'keeping',
            'id_model' => $modelToner->id,
        ]);
        Supply::query()->create([
            'quanity' => 2,
            'status_transfer' => 'keeping',
            'id_model' => $modelDrum->id,
        ]);

        $json = $this->actingAs($user)->getJson(
            route('spa.bootstrap', [
                'path' => '/supplies',
                'filter_type' => (string) $typeToner->id,
            ])
        );

        $json->assertOk();
        $json->assertJsonPath('component', 'Supplies/Index');
        $data = $json->json('props.supplies.data');
        $this->assertIsArray($data);
        $this->assertCount(1, $data);
        $this->assertSame($modelToner->id, (int) ($data[0]['id_model'] ?? 0));
    }
}
