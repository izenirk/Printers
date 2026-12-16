<?php

namespace App\Http\Controllers;

use App\Models\Device;
use App\Models\Supply;
use App\Support\PaginationPerPage;
use App\Support\SpaPage;
use Illuminate\Http\Request;

/** Экран архива: устройства и расходники с заполненным archived_at. */
class ArchivedItemsController extends Controller
{
    public function index(Request $request)
    {
        $devicesPerPage = PaginationPerPage::resolve($request, 20, 'devices_per_page');
        $devices = Device::with(['cabinet', 'hardwareModel.maker', 'hardwareModel.type'])
            ->whereNotNull('archived_at')
            ->orderBy('archived_at', 'desc')
            ->paginate($devicesPerPage, ['*'], 'devices_page')
            ->withQueryString()
            ->through(function (Device $d) {
                return [
                    'id' => $d->id,
                    'inv' => $d->inv,
                    'serial_number' => $d->serial_number,
                    'ip' => $d->ip,
                    'model_name' => $d->hardwareModel?->name,
                    'cabinet_name' => $d->cabinet?->name,
                    'archived_at' => $d->archived_at?->format('d.m.Y'),
                ];
            });

        $suppliesPerPage = PaginationPerPage::resolve($request, 20, 'supplies_per_page');
        $supplies = Supply::with(['hardwareModel.maker', 'hardwareModel.type'])
            ->whereNotNull('archived_at')
            ->orderBy('archived_at', 'desc')
            ->paginate($suppliesPerPage, ['*'], 'supplies_page')
            ->withQueryString()
            ->through(function (Supply $s) {
                return [
                    'id' => $s->id,
                    'name' => $s->hardwareModel?->name ?? '—',
                    'quanity' => $s->quanity ?? 0,
                    'archived_at' => $s->archived_at?->format('d.m.Y'),
                ];
            });

        return SpaPage::render('Archived/Index', compact('devices', 'supplies'));
    }
}
