<?php

namespace App\Http\Controllers;

use App\Models\Supply;
use App\Models\TransferOperation;
use App\Support\FilterProps;
use App\Support\PaginationPerPage;
use App\Support\SpaPage;
use App\Support\SupplyBucketBalances;
use App\Support\TransferOperationDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Журнал операций перемещения расходников и создание записей с вложениями. */
class TransferOperationController extends Controller
{
    public function index(Request $request)
    {
        $query = TransferOperation::with(['supply.hardwareModel', 'application'])->orderByDesc('created_at');
        if ($request->filled('supply')) {
            $query->where('id_supply', $request->supply);
        }
        $perPage = PaginationPerPage::resolve($request, 20);
        $operations = $query->paginate($perPage)->withQueryString()
            ->through(function (TransferOperation $op) {
                $row = $op->toArray();
                $row['document_url'] = TransferOperationDocument::url($op);
                $row['document_label'] = TransferOperationDocument::label($op);

                return $row;
            });
        $supplies = Supply::with(['hardwareModel.maker'])->orderBy('id')->get();
        Supply::hydrateBucketBalancesForCollection($supplies);

        return SpaPage::render('TransferOperations/Index', [
            'operations' => $operations,
            'supplies' => $supplies,
            'filters' => FilterProps::strings($request, ['supply']),
        ]);
    }

    public function create()
    {
        $supplies = Supply::with(['hardwareModel.maker'])->orderBy('id')->get();
        Supply::hydrateBucketBalancesForCollection($supplies);

        return SpaPage::render('TransferOperations/Create', [
            'supplies' => $supplies,
            'operations' => TransferOperation::OPERATIONS,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'id_supply' => 'required|exists:supplies,id',
            'quantity' => 'required|integer|min:1',
            'operation' => 'required|in:keeping,at_work,written_off,disposed_of',
            'source_bucket' => 'nullable|in:stock,at_work,written_off',
            'write_off_reason' => 'nullable|string|max:1000',
            'document' => TransferOperationDocument::VALIDATION_RULE,
        ]);

        DB::transaction(function () use ($request, $data) {
            /** @var Supply $supply */
            $supply = Supply::query()->lockForUpdate()->findOrFail($data['id_supply']);

            $path = null;
            if ($request->hasFile('document')) {
                $path = $request->file('document')->store('transfer_docs', 'local');
            }

            $qty = (int) $data['quantity'];
            $stock = (int) ($supply->quanity ?? 0);
            $balances = SupplyBucketBalances::mapBySupplyId([(int) $supply->id]);
            $b = $balances[(int) $supply->id] ?? ['at_work' => 0, 'written_off' => 0, 'disposed_of' => 0];
            $atWork = (int) $b['at_work'];
            $writtenOff = (int) $b['written_off'];
            $disposed = (int) $b['disposed_of'];

            $writeOffReason = trim((string) ($data['write_off_reason'] ?? ''));
            $sourceBucket = (string) ($data['source_bucket'] ?? '');

            $sourceBucketForRow = null;

            switch ($data['operation']) {
                case 'keeping':
                    $supply->quanity = $stock + $qty;
                    break;
                case 'at_work':
                    if ($stock < $qty) {
                        abort(422, "Недостаточно на складе. На складе: {$stock}, требуется: {$qty}.");
                    }
                    $supply->quanity = $stock - $qty;
                    $sourceBucketForRow = 'stock';
                    break;
                case 'written_off':
                    if ($sourceBucket === 'stock') {
                        if ($writeOffReason === '') {
                            abort(422, 'Для списания брака со склада укажите причину.');
                        }
                        if ($stock < $qty) {
                            abort(422, "Недостаточно на складе. На складе: {$stock}, требуется: {$qty}.");
                        }
                        $supply->quanity = $stock - $qty;
                        $sourceBucketForRow = 'stock';
                        break;
                    }
                    if ($atWork < $qty) {
                        abort(422, "Недостаточно в работе. В работе: {$atWork}, требуется: {$qty}.");
                    }
                    $sourceBucketForRow = 'at_work';
                    break;
                case 'disposed_of':
                    if ($writtenOff < $qty) {
                        abort(422, "Недостаточно списанных. Списан: {$writtenOff}, требуется: {$qty}. Сначала проведите операцию «Списан».");
                    }
                    $sourceBucketForRow = 'written_off';
                    break;
            }

            $supply->status_transfer = $data['operation'];
            $supply->save();

            $quantityDelta = match ($data['operation']) {
                'keeping' => $qty,
                default => -$qty,
            };

            $operation = TransferOperation::create([
                'id_supply' => $data['id_supply'],
                'quantity' => $data['quantity'],
                'quantity_delta' => $quantityDelta,
                'operation' => $data['operation'],
                'source_bucket' => $sourceBucketForRow,
                'write_off_reason' => $writeOffReason !== '' ? $writeOffReason : null,
                'document_path' => $path,
            ]);

            activity()
                ->causedBy(auth()->user())
                ->performedOn($supply)
                ->withProperties([
                    'operation_id' => $operation->id,
                    'operation' => $data['operation'],
                    'quantity' => $data['quantity'],
                    'quantity_delta' => $quantityDelta,
                    'source_bucket' => $sourceBucketForRow,
                    'write_off_reason' => $writeOffReason !== '' ? $writeOffReason : null,
                ])
                ->log('Операция перемещения расходного материала');
        });

        return redirect()->route('supplies.index')->with('success', 'Операция добавлена.');
    }

    public function destroy(TransferOperation $transfer_operation)
    {
        if ($transfer_operation->document_path && Storage::disk('local')->exists($transfer_operation->document_path)) {
            Storage::disk('local')->delete($transfer_operation->document_path);
        }
        $transfer_operation->delete();

        return redirect()->route('supplies.index')->with('success', 'Операция удалена.');
    }

    public function downloadDocument(TransferOperation $transfer_operation)
    {
        $path = (string) ($transfer_operation->document_path ?? '');
        if (! TransferOperationDocument::isDownloadable($transfer_operation)) {
            abort(404);
        }
        if (! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return Storage::disk('local')->download(
            $path,
            TransferOperationDocument::downloadFilename($transfer_operation),
        );
    }
}
