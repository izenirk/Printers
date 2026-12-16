<?php

namespace App\Http\Controllers;

use App\Models\HardwareModel;
use App\Models\Maker;
use App\Models\Supply;
use App\Models\TransferOperation;
use App\Models\Type;
use App\Support\CsvExcelExport;
use App\Support\FilterProps;
use App\Support\PaginationPerPage;
use App\Support\SpaPage;
use App\Support\TransferOperationDocument;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Response;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Список расходников, отчёты, операции с остатками и архивом (изменения — senior). */
class SupplyController extends Controller
{
    public function index(Request $request)
    {
        Log::info('supplies.index request', [
            'method' => $request->method(),
            'path' => $request->path(),
            'query' => $request->query(),
            'referer' => $request->headers->get('referer'),
            'x_inertia' => $request->headers->get('x-inertia'),
            'user_agent' => $request->userAgent(),
            'user_id' => optional($request->user())->id,
        ]);

        $query = Supply::query()->with(['hardwareModel.maker', 'hardwareModel.type'])->notArchived();

        if ($request->filled('filter_type')) {
            $query->whereHas('hardwareModel', fn ($q) => $q->where('id_type', $request->filter_type));
        }
        if ($request->filled('filter_model')) {
            $query->where('id_model', $request->filter_model);
        }
        if ($request->filled('filter_maker')) {
            $query->whereHas('hardwareModel', fn ($q) => $q->where('id_maker', $request->filter_maker));
        }
        $this->applySupplySearchFilter($query, $request->input('search'));

        $sort = $request->get('sort', 'id');
        $dir = strtolower($request->get('dir', 'asc')) === 'desc' ? 'desc' : 'asc';
        $allowedSort = ['id', 'type', 'maker', 'model'];
        if (in_array($sort, $allowedSort)) {
            if ($sort === 'id') {
                $query->orderBy('supplies.id', $dir);
            } else {
                $query->leftJoin('hardware_models', 'supplies.id_model', '=', 'hardware_models.id')
                    ->leftJoin('types', 'hardware_models.id_type', '=', 'types.id')
                    ->leftJoin('makers', 'hardware_models.id_maker', '=', 'makers.id')
                    ->select('supplies.*');
                if ($sort === 'type') {
                    $query->orderBy('types.name', $dir);
                } elseif ($sort === 'maker') {
                    $query->orderBy('makers.name', $dir);
                } else {
                    $query->orderBy('hardware_models.name', $dir);
                }
            }
        } else {
            $query->orderBy('supplies.id', 'asc');
        }

        $suppliesPerPage = PaginationPerPage::resolve($request, 25);
        $supplies = $query->paginate($suppliesPerPage)->withQueryString();
        Supply::hydrateBucketBalancesForCollection($supplies->getCollection());

        $makers = Maker::orderBy('name')->get();
        $types = Type::where('category', Type::CATEGORY_SUPPLY)->orderBy('name')->get();
        $models = HardwareModel::with('maker', 'type')
            ->whereHas('type', fn ($q) => $q->where('category', Type::CATEGORY_SUPPLY))
            ->orderBy('name')->get();

        $onPageModelIds = collect($supplies->items())->pluck('id_model')->unique()->filter()->values();
        foreach ($onPageModelIds as $mid) {
            if (! $models->contains('id', $mid)) {
                $hm = HardwareModel::with('maker', 'type')->find($mid);
                if ($hm) {
                    $models->push($hm);
                }
            }
        }
        $models = $models->sortBy('name')->values();

        $supplyFilterHints = Supply::query()
            ->notArchived()
            ->whereNotNull('id_model')
            ->distinct()
            ->pluck('id_model')
            ->map(fn ($id) => ['m' => (int) $id])
            ->values()
            ->all();

        if ($request->filled('op_date_from') || $request->filled('op_date_to')) {
            $rules = [
                'op_date_from' => ['nullable', 'date'],
                'op_date_to' => ['nullable', 'date'],
            ];
            if ($request->filled('op_date_from') && $request->filled('op_date_to')) {
                $rules['op_date_to'][] = 'after_or_equal:op_date_from';
            }
            $request->validate($rules);
        }

        $transferOperationsQuery = TransferOperation::query()
            ->with(['supply.hardwareModel', 'application:id,external_id'])
            ->orderByDesc('created_at');
        if ($request->filled('op_supply')) {
            $transferOperationsQuery->where('id_supply', $request->op_supply);
        }
        if ($request->filled('op_date_from')) {
            $transferOperationsQuery->whereDate('transfer_operations.created_at', '>=', $request->date('op_date_from'));
        }
        if ($request->filled('op_date_to')) {
            $transferOperationsQuery->whereDate('transfer_operations.created_at', '<=', $request->date('op_date_to'));
        }
        $operationsPerPage = PaginationPerPage::resolve($request, 20, 'operations_per_page');
        $transferOperations = $transferOperationsQuery
            ->paginate($operationsPerPage, ['*'], 'operations_page')
            ->withQueryString()
            ->through(function (TransferOperation $op) {
                $row = $op->toArray();
                $row['document_url'] = TransferOperationDocument::url($op);
                $row['document_label'] = TransferOperationDocument::label($op);

                return $row;
            });

        $transferOperationSupplies = Supply::query()
            ->with(['hardwareModel.maker'])
            ->orderBy('id')
            ->get();
        Supply::hydrateBucketBalancesForCollection($transferOperationSupplies);

        return SpaPage::render('Supplies/Index', [
            'supplies' => $supplies,
            'makers' => $makers,
            'types' => $types,
            'models' => $models,
            'supplyFilterHints' => $supplyFilterHints,
            'transferOperations' => $transferOperations,
            'transferOperationSupplies' => $transferOperationSupplies,
            'transferOperationFilters' => FilterProps::strings($request, ['op_supply', 'op_date_from', 'op_date_to']),
            'filters' => FilterProps::strings($request, [
                'search', 'filter_type', 'filter_model', 'filter_maker', 'sort', 'dir',
            ], [
                'search' => '',
                'sort' => 'id',
                'dir' => 'asc',
            ]),
        ]);
    }

    public function report(Request $request): StreamedResponse|HttpResponse
    {
        $request->validate([
            'format' => 'nullable|in:csv,pdf',
            'filter_type' => 'nullable|exists:types,id',
            'filter_model' => 'nullable|exists:hardware_models,id',
            'filter_maker' => 'nullable|exists:makers,id',
            'search' => 'nullable|string|max:255',
            'filter_status_transfer' => 'nullable|in:keeping,at_work,written_off,disposed_of',
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
        ]);

        $query = Supply::query()->with(['hardwareModel.maker', 'hardwareModel.type'])->notArchived();

        if ($request->filled('filter_type')) {
            $query->whereHas('hardwareModel', fn ($q) => $q->where('id_type', $request->filter_type));
        }
        if ($request->filled('filter_model')) {
            $query->where('id_model', $request->filter_model);
        }
        if ($request->filled('filter_maker')) {
            $query->whereHas('hardwareModel', fn ($q) => $q->where('id_maker', $request->filter_maker));
        }
        $this->applySupplySearchFilter($query, $request->input('search'));
        if ($request->filled('filter_status_transfer')) {
            $query->where('status_transfer', $request->filter_status_transfer);
        }
        if ($request->filled('date_from')) {
            $query->whereDate('supplies.created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('supplies.created_at', '<=', $request->date_to);
        }

        $format = strtolower((string) $request->input('format', 'csv'));
        if ($format === 'pdf') {
            $typeName = $request->filled('filter_type')
                ? (Type::query()->find($request->integer('filter_type'))?->name ?? '—')
                : 'Все';
            $modelName = $request->filled('filter_model')
                ? (HardwareModel::query()->find($request->integer('filter_model'))?->name ?? '—')
                : 'Все';
            $makerName = $request->filled('filter_maker')
                ? (Maker::query()->find($request->integer('filter_maker'))?->name ?? '—')
                : 'Все';
            $statusTransferLabel = 'Все';
            if ($request->filled('filter_status_transfer')) {
                $code = (string) $request->input('filter_status_transfer');
                $statusTransferLabel = Supply::STATUS_TRANSFER_LABELS[$code] ?? $code;
            }

            $pdf = Pdf::loadView('reports.supplies_pdf', [
                'supplies' => tap($query->orderBy('supplies.id')->get(), fn ($c) => Supply::hydrateBucketBalancesForCollection($c)),
                'filters' => [
                    'type' => $typeName,
                    'model' => $modelName,
                    'maker' => $makerName,
                    'status_transfer' => $statusTransferLabel,
                    'date_from' => $request->filled('date_from') ? Carbon::parse((string) $request->input('date_from'))->format('d.m.Y') : '—',
                    'date_to' => $request->filled('date_to') ? Carbon::parse((string) $request->input('date_to'))->format('d.m.Y') : '—',
                ],
                'generatedAt' => now()->format('d.m.Y'),
            ])->setPaper('a4', 'landscape');

            $filename = Lang::get('reports.filename.supplies_list').'_'.date('Y-m-d_His').'.pdf';

            return $pdf->download($filename);
        }

        $filename = Lang::get('reports.filename.supplies_list').'_'.date('Y-m-d_His').'.csv';

        return Response::stream(function () use ($query) {
            $csv = CsvExcelExport::fromStream(CsvExcelExport::openStream());
            $csv->writeRow(Lang::get('reports.csv.supplies_inventory'));
            $query->orderBy('supplies.id')->chunk(200, function ($rows) use ($csv) {
                Supply::hydrateBucketBalancesForCollection($rows);
                foreach ($rows as $s) {
                    $csv->writeRow([
                        CsvExcelExport::textCell($s->hardwareModel?->type?->name ?? ''),
                        CsvExcelExport::textCell($s->hardwareModel?->maker?->name ?? ''),
                        CsvExcelExport::textCell($s->hardwareModel?->name ?? ''),
                        $s->quanity ?? 0,
                        $s->quanity_at_work ?? 0,
                        $s->quanity_written_off ?? 0,
                        $s->quanity_disposed_of ?? 0,
                    ]);
                }
            });
        }, 200, CsvExcelExport::downloadHeaders($filename));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'quanity' => 'required|integer|min:0',
            'id_model' => 'required|exists:hardware_models,id',
        ]);

        $this->assertSupplyModelIsValidCategory((int) $data['id_model']);
        $this->assertUniqueSupplyTypeMakerAndName((int) $data['id_model']);

        // Начальный остаток всегда считается "на хранении".
        $data['status_transfer'] = 'keeping';
        $supply = Supply::create($data);
        activity()->causedBy(auth()->user())->performedOn($supply)->log('Расходный материал добавлен');

        return redirect()->route('supplies.index')->with('success', 'Расходный материал добавлен.');
    }

    public function update(Request $request, Supply $supply)
    {
        $data = $request->validate([
            // Редактирование остатка вручную запрещаем — учёт ведётся через операции перемещения.
            'quanity' => 'prohibited',
            'id_model' => 'nullable|exists:hardware_models,id',
        ]);

        if (array_key_exists('id_model', $data) && $data['id_model'] !== null) {
            $this->assertSupplyModelIsValidCategory((int) $data['id_model']);
            $this->assertUniqueSupplyTypeMakerAndName((int) $data['id_model'], $supply->id);
        }

        $supply->update($data);
        activity()->causedBy(auth()->user())->performedOn($supply)->log('Расходный материал изменён');

        return redirect()->route('supplies.index')->with('success', 'Расходный материал обновлён.');
    }

    public function destroy(Supply $supply)
    {
        $wasArchived = $supply->archived_at !== null;

        if ($supply->transferOperations()->exists()) {
            $message = 'Расходный материал нельзя удалить: с ним проведены операции перемещения. Можно перенести в архив.';

            return $wasArchived
                ? redirect()->route('archived.index', ['tab' => 'supplies'])->with('error', $message)
                : redirect()->route('supplies.index')->with('error', $message);
        }

        activity()->causedBy(auth()->user())->performedOn($supply)->log(
            $wasArchived ? 'Расходный материал удалён из архива' : 'Расходный материал удалён'
        );
        $supply->delete();

        if ($wasArchived) {
            return redirect()
                ->route('archived.index', ['tab' => 'supplies'])
                ->with('success', 'Расходный материал удалён из архива.');
        }

        return redirect()->route('supplies.index')->with('success', 'Расходный материал удалён.');
    }

    public function archive(Supply $supply)
    {
        $supply->update(['archived_at' => now()]);
        try {
            activity()->causedBy(auth()->user())->performedOn($supply)->log('Расходный материал перенесён в архив');
        } catch (\Throwable $e) {
            // Таблица activity_log может отсутствовать до публикации миграций пакета
        }

        return redirect()->route('supplies.index')->with('success', 'Расходный материал перенесён в архив.');
    }

    public function restoreBulk(Request $request)
    {
        $data = $request->validate([
            'supply_ids' => 'required|array|min:1',
            'supply_ids.*' => 'integer|exists:supplies,id',
        ]);

        $ids = array_values(array_unique($data['supply_ids']));

        $supplies = Supply::query()
            ->whereIn('id', $ids)
            ->whereNotNull('archived_at')
            ->get();

        foreach ($supplies as $supply) {
            $supply->update(['archived_at' => null]);
            try {
                activity()->causedBy(auth()->user())->performedOn($supply)->log('Расходный материал восстановлен из архива');
            } catch (\Throwable $e) {
            }
        }

        $count = $supplies->count();

        return redirect()->route('archived.index', ['tab' => 'supplies'])->with(
            'success',
            $count > 0
                ? "Восстановлено расходных материалов: {$count}."
                : 'Ни одну из выбранных позиций не удалось восстановить.'
        );
    }

    public function restore(Supply $supply)
    {
        $supply->update(['archived_at' => null]);
        try {
            activity()->causedBy(auth()->user())->performedOn($supply)->log('Расходный материал восстановлен из архива');
        } catch (\Throwable $e) {
        }

        return redirect()->route('archived.index', ['tab' => 'supplies'])->with('success', 'Расходный материал восстановлен.');
    }

    public function deleteBulkFromArchive(Request $request)
    {
        $data = $request->validate([
            'supply_ids' => 'required|array|min:1',
            'supply_ids.*' => 'integer|exists:supplies,id',
        ]);

        $ids = array_values(array_unique($data['supply_ids']));

        $supplies = Supply::query()
            ->whereIn('id', $ids)
            ->whereNotNull('archived_at')
            ->get();

        $deleted = 0;
        $skipped = 0;

        foreach ($supplies as $supply) {
            if ($supply->transferOperations()->exists()) {
                $skipped++;

                continue;
            }

            activity()->causedBy(auth()->user())->performedOn($supply)->log('Расходный материал удалён из архива');
            $supply->delete();
            $deleted++;
        }

        $msg = $deleted > 0
            ? "Удалено расходных материалов из архива: {$deleted}."
            : 'Ни одну из выбранных позиций не удалось удалить из архива.';

        if ($skipped > 0) {
            $msg .= " Пропущено (есть операции перемещения): {$skipped}.";
        }

        return redirect()->route('archived.index', ['tab' => 'supplies'])->with('success', $msg);
    }

    /**
     * Поиск по ID, наименованию модели, производителю и типу.
     */
    private function applySupplySearchFilter(\Illuminate\Database\Eloquent\Builder $query, mixed $search): void
    {
        $term = trim((string) ($search ?? ''));
        if ($term === '') {
            return;
        }

        $like = '%'.$term.'%';
        $query->where(function ($q) use ($like, $term) {
            $q->whereHas('hardwareModel', function ($hm) use ($like) {
                $hm->where('name', 'like', $like)
                    ->orWhereHas('maker', fn ($m) => $m->where('name', 'like', $like))
                    ->orWhereHas('type', fn ($t) => $t->where('name', 'like', $like));
            });
            if (ctype_digit($term)) {
                $q->orWhere('supplies.id', (int) $term);
            }
        });
    }

    /**
     * Нельзя иметь две неархивные позиции расходников с одинаковой тройкой
     * (тип + производитель + наименование модели расходника).
     */
    private function assertUniqueSupplyTypeMakerAndName(int $hardwareModelId, ?int $ignoreSupplyId = null): void
    {
        $model = HardwareModel::query()->find($hardwareModelId);
        if ($model === null) {
            return;
        }

        $q = Supply::query()->notArchived()->whereHas('hardwareModel', function ($rel) use ($model) {
            $rel
                ->where('id_type', $model->id_type)
                ->where('id_maker', $model->id_maker)
                ->where('name', $model->name);
        });

        if ($ignoreSupplyId !== null) {
            $q->where('id', '!=', $ignoreSupplyId);
        }

        if ($q->exists()) {
            throw ValidationException::withMessages([
                'id_model' => [
                    'Уже есть неархивный расходный материал с такой же комбинацией «тип + производитель + наименование». Дубликат создать нельзя — выберите другую комбинацию или архивируйте существующую позицию.',
                ],
            ]);
        }
    }

    private function assertSupplyModelIsValidCategory(int $hardwareModelId): void
    {
        $ok = HardwareModel::query()
            ->whereKey($hardwareModelId)
            ->whereHas('type', fn ($t) => $t->where('category', Type::CATEGORY_SUPPLY))
            ->exists();

        if (! $ok) {
            throw ValidationException::withMessages([
                'id_model' => ['Выберите модель из категории «Расходный материал».'],
            ]);
        }
    }
}
