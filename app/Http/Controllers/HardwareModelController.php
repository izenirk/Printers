<?php

namespace App\Http\Controllers;

use App\Models\HardwareModel;
use Illuminate\Http\Request;

/** CRUD моделей устройств/расходников (подтипы device|supply в запросах). */
class HardwareModelController extends Controller
{
    private static function modelsSubFrom(Request $request): string
    {
        $sub = $request->input('models_sub', $request->query('models_sub', 'device'));

        return in_array($sub, ['device', 'supply'], true) ? $sub : 'device';
    }

    /**
     * @return array<string, mixed>
     */
    private static function handbooksModelsRedirectParams(Request $request): array
    {
        $params = ['tab' => 'models', 'models_sub' => self::modelsSubFrom($request)];

        foreach ([
            'model_page',
            'model_per_page',
            'maker',
            'model_search',
            'model_type',
            'sort',
            'dir',
        ] as $key) {
            $value = $request->query($key);
            if ($value === null || $value === '') {
                $value = $request->input($key);
            }
            if ($value !== null && $value !== '') {
                $params[$key] = $value;
            }
        }

        return $params;
    }

    public function index(Request $request)
    {
        return redirect()->route('handbooks.index', array_merge(
            ['tab' => 'models', 'models_sub' => self::modelsSubFrom($request)],
            $request->only(['maker', 'sort', 'dir', 'model_page', 'model_search'])
        ));
    }

    public function create(Request $request)
    {
        return redirect()->route('handbooks.index', [
            'tab' => 'models',
            'models_sub' => self::modelsSubFrom($request),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'id_maker' => 'required|exists:makers,id',
            'id_type' => 'required|exists:types,id',
            'related_ids' => 'nullable|array',
            'related_ids.*' => 'exists:hardware_models,id',
        ]);
        $relatedIds = $data['related_ids'] ?? [];
        unset($data['related_ids']);
        $model = HardwareModel::create($data);
        self::syncRelatedModels($model, $relatedIds, self::modelsSubFrom($request));
        activity()->causedBy(auth()->user())->performedOn($model)->log('Модель добавлена');

        return redirect()->route('handbooks.index', self::handbooksModelsRedirectParams($request), 303)->with('success', 'Модель добавлена.');
    }

    public function edit(Request $request, HardwareModel $hardware_model)
    {
        return redirect()->route('handbooks.index', [
            'tab' => 'models',
            'models_sub' => self::modelsSubFrom($request),
        ]);
    }

    public function update(Request $request, HardwareModel $hardware_model)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'id_maker' => 'required|exists:makers,id',
            'id_type' => 'required|exists:types,id',
            'related_ids' => 'nullable|array',
            'related_ids.*' => 'exists:hardware_models,id',
        ]);
        $relatedIds = $data['related_ids'] ?? [];
        unset($data['related_ids']);
        $hardware_model->update($data);
        self::syncRelatedModels($hardware_model, $relatedIds, self::modelsSubFrom($request));
        activity()->causedBy(auth()->user())->performedOn($hardware_model)->log('Модель изменена');

        return redirect()->route('handbooks.index', self::handbooksModelsRedirectParams($request), 303)->with('success', 'Модель обновлена.');
    }

    public function destroy(Request $request, HardwareModel $hardware_model)
    {
        $hardware_model->relatedModels()->detach();
        $hardware_model->relatedDeviceModels()->detach();
        if ($hardware_model->devices()->exists() || $hardware_model->supplies()->exists()) {
            return redirect()->route('handbooks.index', self::handbooksModelsRedirectParams($request), 303)->with('error', 'Нельзя удалить модель с устройствами или расходниками.');
        }
        activity()->causedBy(auth()->user())->performedOn($hardware_model)->log('Модель удалена');
        $hardware_model->delete();

        return redirect()->route('handbooks.index', self::handbooksModelsRedirectParams($request), 303)->with('success', 'Модель удалена.');
    }

    /**
     * @param  array<int, int|string>  $relatedIds
     */
    private static function syncRelatedModels(HardwareModel $model, array $relatedIds, string $modelsSub): void
    {
        if ($modelsSub === 'supply') {
            $model->relatedDeviceModels()->sync($relatedIds);

            return;
        }

        $model->relatedModels()->sync($relatedIds);
    }
}
