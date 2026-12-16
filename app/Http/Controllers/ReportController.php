<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Support\CsvExcelExport;
use App\Support\SpaPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Раздел отчётов в SPA (список отчётов и выгрузки по готовым шаблонам). */
class ReportController extends Controller
{
    public function index()
    {
        return SpaPage::render('Reports/Index');
    }

    public function completedApplications(Request $request): StreamedResponse|\Symfony\Component\HttpFoundation\Response
    {
        $request->validate([
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date|after_or_equal:date_from',
        ]);

        $query = Application::query()
            ->with(['device.cabinet', 'device.hardwareModel', 'user', 'initiator'])
            ->where('status', 'completed');

        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $applications = $query->orderBy('created_at')->get();

        if ($request->get('format') === 'csv') {
            $filename = Lang::get('reports.filename.completed_applications').'_'.date('Y-m-d_His').'.csv';

            return Response::stream(function () use ($applications) {
                $csv = CsvExcelExport::fromStream(CsvExcelExport::openStream());
                $csv->writeRow(Lang::get('reports.csv.completed_applications'));
                foreach ($applications as $a) {
                    $deviceLabel = $a->device?->hardwareModel?->name ?? $a->device?->inv ?? '';
                    $csv->writeRow([
                        CsvExcelExport::dateCell($a->created_at),
                        CsvExcelExport::textCell($a->name),
                        CsvExcelExport::textCell($a->work_type ?? ''),
                        CsvExcelExport::textCell($deviceLabel),
                        CsvExcelExport::textCell($a->device?->cabinet?->name ?? ''),
                        CsvExcelExport::textCell($a->user?->full_name ?? ''),
                        CsvExcelExport::textCell($a->emp_description ?? ''),
                    ]);
                }
            }, 200, CsvExcelExport::downloadHeaders($filename));
        }

        return SpaPage::render('Reports/CompletedApplications', compact('applications'));
    }
}
