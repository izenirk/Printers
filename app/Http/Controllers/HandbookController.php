<?php

namespace App\Http\Controllers;

use App\Models\Cabinet;
use App\Models\HardwareModel;
use App\Models\Maker;
use App\Models\Type;
use App\Support\FilterProps;
use App\Support\PaginationPerPage;
use App\Support\SpaPage;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/** Справочники в одном экране (вкладки): кабинеты, производители, модели, типы. */
class HandbookController extends Controller
{
    public function index(Request $request)
    {
        $tab = $request->get('tab', 'cabinets');
        if (! in_array($tab, ['cabinets', 'makers', 'models', 'types'], true)) {
            $tab = 'cabinets';
        }

        $user = $request->user();
        $isSenior = $user && $user->isSenior();

        $defaultCabinetFilters = ['cabinet_search' => '', 'cabinet_sort' => 'name', 'cabinet_dir' => 'asc'];
        $defaultMakerFilters = ['maker_search' => '', 'maker_sort' => 'name', 'maker_dir' => 'asc'];
        $defaultTypeFilters = ['type_search' => '', 'type_category' => '', 'type_sort' => 'name', 'type_dir' => 'asc'];
        $defaultModelFilters = [
            'maker' => '',
            'model_search' => '',
            'model_type' => '',
            'sort' => 'name',
            'dir' => 'asc',
            'models_sub' => 'device',
        ];

        if (! $isSenior) {
            return SpaPage::render('Handbooks/Index', [
                'activeTab' => $tab,
                'isSenior' => false,
                'cabinets' => self::blankPaginator($request, 'cabinet_page'),
                'makersPaginator' => self::blankPaginator($request, 'maker_page'),
                'typesPaginator' => self::blankPaginator($request, 'type_page'),
                'models' => self::blankPaginator($request, 'model_page'),
                'makersList' => [],
                'typesList' => [],
                'allModels' => [],
                'cabinetFilters' => $defaultCabinetFilters,
                'makerFilters' => $defaultMakerFilters,
                'typeFilters' => $defaultTypeFilters,
                'modelFilters' => $defaultModelFilters,
            ]);
        }

        $cabinetPage = max(1, (int) $request->get('cabinet_page', 1));
        $cabinetsQuery = Cabinet::withCount('devices');
        if ($request->filled('cabinet_search')) {
            $cabinetsQuery->where('name', 'like', '%'.$request->cabinet_search.'%');
        }
        $cabinetSort = $request->get('cabinet_sort', 'name');
        if (! in_array($cabinetSort, ['name', 'devices_count'], true)) {
            $cabinetSort = 'name';
        }
        $cabinetDir = strtolower($request->get('cabinet_dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        if ($cabinetSort === 'devices_count') {
            $cabinetsQuery->orderBy('devices_count', $cabinetDir);
        } else {
            $cabinetsQuery->orderBy('name', $cabinetDir);
        }
        $cabinetPerPage = PaginationPerPage::resolve($request, 20, 'cabinet_per_page');
        $cabinets = $cabinetsQuery->paginate($cabinetPerPage, ['*'], 'cabinet_page', $cabinetPage)
            ->withQueryString();

        $makerPage = max(1, (int) $request->get('maker_page', 1));
        $makersQuery = Maker::withCount('hardwareModels');
        if ($request->filled('maker_search')) {
            $makersQuery->where('name', 'like', '%'.$request->maker_search.'%');
        }
        $makerSort = $request->get('maker_sort', 'name');
        if (! in_array($makerSort, ['name', 'models_count'], true)) {
            $makerSort = 'name';
        }
        $makerDir = strtolower($request->get('maker_dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        if ($makerSort === 'models_count') {
            $makersQuery->orderBy('hardware_models_count', $makerDir);
        } else {
            $makersQuery->orderBy('name', $makerDir);
        }
        $makerPerPage = PaginationPerPage::resolve($request, 20, 'maker_per_page');
        $makersPaginator = $makersQuery->paginate($makerPerPage, ['*'], 'maker_page', $makerPage)
            ->withQueryString();

        $typePage = max(1, (int) $request->get('type_page', 1));
        $typesQuery = Type::withCount('hardwareModels');
        if ($request->filled('type_search')) {
            $typesQuery->where('name', 'like', '%'.$request->type_search.'%');
        }
        if ($request->filled('type_category') && $request->type_category !== '') {
            $cat = self::normalizeTypeCategoryFilter($request->type_category);
            if ($cat !== null) {
                $typesQuery->where('category', $cat);
            }
        }
        $typeSort = $request->get('type_sort', 'name');
        if (! in_array($typeSort, ['name', 'category', 'models_count'], true)) {
            $typeSort = 'name';
        }
        $typeDir = strtolower($request->get('type_dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        if ($typeSort === 'category') {
            $typesQuery->orderBy('category', $typeDir);
        } elseif ($typeSort === 'models_count') {
            $typesQuery->orderBy('hardware_models_count', $typeDir);
        } else {
            $typesQuery->orderBy('name', $typeDir);
        }
        $typePerPage = PaginationPerPage::resolve($request, 20, 'type_per_page');
        $typesPaginator = $typesQuery->paginate($typePerPage, ['*'], 'type_page', $typePage)
            ->withQueryString();

        $modelsSub = $request->get('models_sub', 'device');
        if (! in_array($modelsSub, ['device', 'supply'], true)) {
            $modelsSub = 'device';
        }
        $modelsCategory = $modelsSub === 'supply' ? Type::CATEGORY_SUPPLY : Type::CATEGORY_DEVICE;

        $modelsQuery = HardwareModel::query()->with(['maker', 'type']);
        $modelsQuery->whereHas('type', fn ($q) => $q->where('category', $modelsCategory));
        if ($request->filled('maker')) {
            $modelsQuery->where('id_maker', $request->maker);
        }
        if ($request->filled('model_search')) {
            $modelsQuery->where('hardware_models.name', 'like', '%'.$request->model_search.'%');
        }
        if ($request->filled('model_type')) {
            $tid = (int) $request->model_type;
            if ($tid > 0 && Type::query()->whereKey($tid)->where('category', $modelsCategory)->exists()) {
                $modelsQuery->where('hardware_models.id_type', $tid);
            }
        }

        $sort = $request->get('sort', 'name');
        if (! in_array($sort, ['name', 'maker', 'type'], true)) {
            $sort = 'name';
        }
        $dir = strtolower($request->get('dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        if ($sort === 'maker') {
            $modelsQuery->leftJoin('makers', 'hardware_models.id_maker', '=', 'makers.id')
                ->select('hardware_models.*')
                ->orderBy('makers.name', $dir);
        } elseif ($sort === 'type') {
            $modelsQuery->leftJoin('types', 'hardware_models.id_type', '=', 'types.id')
                ->select('hardware_models.*')
                ->orderBy('types.name', $dir);
        } else {
            $modelsQuery->orderBy('hardware_models.name', $dir);
        }

        $modelPage = max(1, (int) $request->get('model_page', 1));
        $modelPerPage = PaginationPerPage::resolve($request, 20, 'model_per_page');
        $models = $modelsQuery->paginate($modelPerPage, ['*'], 'model_page', $modelPage)->withQueryString();
        $isDeviceModelsTab = $modelsCategory === Type::CATEGORY_DEVICE;
        $models->load([
            'maker',
            'type',
            $isDeviceModelsTab ? 'relatedModels.maker' : 'relatedDeviceModels.maker',
        ]);
        $models->getCollection()->transform(function (HardwareModel $m) use ($isDeviceModelsTab) {
            $related = $isDeviceModelsTab ? $m->relatedModels : $m->relatedDeviceModels;

            return [
                'id' => $m->id,
                'name' => $m->name,
                'id_maker' => $m->id_maker,
                'id_type' => $m->id_type,
                'maker' => $m->maker ? ['id' => $m->maker->id, 'name' => $m->maker->name] : null,
                'type' => $m->type ? ['id' => $m->type->id, 'name' => $m->type->name, 'category' => $m->type->category] : null,
                'related_model_ids' => $related->pluck('id')->values()->all(),
            ];
        });

        $makersList = Maker::orderBy('name')->get();
        $typesList = Type::orderBy('name')->get();
        $allModels = HardwareModel::with(['maker', 'type'])->orderBy('name')->get();

        return SpaPage::render('Handbooks/Index', [
            'activeTab' => $tab,
            'isSenior' => true,
            'cabinets' => $cabinets,
            'makersPaginator' => $makersPaginator,
            'typesPaginator' => $typesPaginator,
            'models' => $models,
            'makersList' => $makersList,
            'typesList' => $typesList,
            'allModels' => $allModels,
            'cabinetFilters' => FilterProps::strings($request, ['cabinet_search', 'cabinet_sort', 'cabinet_dir'], $defaultCabinetFilters),
            'makerFilters' => FilterProps::strings($request, ['maker_search', 'maker_sort', 'maker_dir'], $defaultMakerFilters),
            'typeFilters' => FilterProps::strings($request, ['type_search', 'type_category', 'type_sort', 'type_dir'], $defaultTypeFilters),
            'modelFilters' => FilterProps::strings($request, ['maker', 'model_search', 'model_type', 'sort', 'dir', 'models_sub'], $defaultModelFilters),
        ]);
    }

    /**
     * Фильтр вкладки «типы»: device | supplies или устаревшие 0 | 1 из закладок.
     */
    private static function normalizeTypeCategoryFilter(mixed $value): ?string
    {
        if (is_string($value)) {
            $v = strtolower(trim($value));
            if ($v === 'supplies' || $v === '1') {
                return Type::CATEGORY_SUPPLY;
            }
            if ($v === 'device' || $v === '0') {
                return Type::CATEGORY_DEVICE;
            }

            return null;
        }
        if ($value === 1 || $value === 0) {
            return ((int) $value) === 1 ? Type::CATEGORY_SUPPLY : Type::CATEGORY_DEVICE;
        }

        return null;
    }

    private static function blankPaginator(Request $request, string $pageName): LengthAwarePaginator
    {
        $page = max(1, (int) $request->get($pageName, 1));
        $perPageParam = match ($pageName) {
            'cabinet_page' => 'cabinet_per_page',
            'maker_page' => 'maker_per_page',
            'type_page' => 'type_per_page',
            'model_page' => 'model_per_page',
            default => 'per_page',
        };
        $perPage = PaginationPerPage::resolve($request, 20, $perPageParam);

        return new LengthAwarePaginator(
            collect(),
            0,
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'pageName' => $pageName,
                'query' => $request->query(),
            ]
        );
    }
}
