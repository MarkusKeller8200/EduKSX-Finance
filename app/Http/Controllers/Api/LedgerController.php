<?php

namespace App\Http\Controllers\Api;

use App\Finance\LedgerService;
use App\Finance\ReportService;
use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceData;
use App\Models\Invoice;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class LedgerController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Ledger::query()->orderByDesc('year')->get()->map(fn (Ledger $l) => [
                'id' => $l->id, 'year' => $l->year, 'title' => $l->title, 'updated_at' => $l->updated_at?->toIso8601String(),
            ]),
        ]);
    }

    public function show(Ledger $ledger, LedgerService $service): JsonResponse
    {
        return response()->json(['data' => ['id' => $ledger->id, 'year' => $ledger->year, 'title' => $ledger->title] + $service->summary($ledger)]);
    }

    /** Auswertung nach HRM2, gegliedert nach Sachgruppe, Funktion oder Kostenstelle */
    public function report(Request $request, Ledger $ledger, ReportService $reports): JsonResponse
    {
        $data = $request->validate(['dimension' => ['sometimes', 'in:account_group,function,cost_center']]);
        $dimension = ['account_group' => 'sachgruppe', 'function' => 'funktion', 'cost_center' => 'kostenstelle'][$data['dimension'] ?? 'account_group'];
        $report = $reports->report($ledger, $dimension);

        return response()->json(['data' => ['ledger_id' => $ledger->id, 'year' => $ledger->year, 'dimension' => $data['dimension'] ?? 'account_group',
            'sections' => $report['sections'], 'totals' => $report['totals']]]);
    }

    public function invoices(Ledger $ledger): JsonResponse
    {
        $accounts = LedgerAccount::query()->where('ledger_id', $ledger->id)->pluck('id');

        return response()->json([
            'data' => Invoice::query()->whereIn('ledger_account_id', $accounts)->with('receipt')->orderBy('invoiced_on')->orderBy('sort_order')->get()
                ->map(fn (Invoice $i) => InvoiceData::make($i)),
        ]);
    }
}
