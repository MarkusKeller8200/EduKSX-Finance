<?php

namespace App\Http\Controllers;

use App\Finance\Excel\ReportWorkbook;
use App\Finance\Hrm2;
use App\Finance\ReportService;
use App\Models\Ledger;
use EduKSX\Core\Settings\Settings;
use EduKSX\Core\Spreadsheet\Download;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/** Auswertung nach HRM2 und Kontierungshilfe */
final class ReportController extends Controller
{
    public function show(Request $request, Ledger $ledger, ReportService $service): Response
    {
        $dimension = $request->string('gliederung')->toString();
        $dimension = array_key_exists($dimension, ReportService::DIMENSIONS) ? $dimension : 'sachgruppe';

        return Inertia::render('reports/show', [
            'ledger' => $ledger->only(['id', 'year', 'title']),
            'years' => Ledger::query()->orderByDesc('year')->get(['id', 'year']),
            'dimensions' => ReportService::DIMENSIONS,
            'report' => $service->report($ledger, $dimension),
        ]);
    }

    public function export(Ledger $ledger, ReportWorkbook $workbook): HttpResponse
    {
        return Download::file(
            $workbook->build($ledger),
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            "HRM2-Auswertung-{$ledger->year}.xlsx",
        );
    }

    public function guide(Settings $settings): Response
    {
        return Inertia::render('reports/guide', [
            'groups' => Hrm2::GROUPS,
            'classes' => Hrm2::CLASSES,
            'functions' => Hrm2::FUNCTIONS,
            'ict' => Hrm2::ICT_GUIDE,
            'threshold_chf' => $settings->int('finance.capitalization_threshold_chf'),
        ]);
    }
}
