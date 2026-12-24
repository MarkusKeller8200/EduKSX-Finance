<?php

namespace App\Http\Controllers\Api;

use App\Finance\LedgerService;
use App\Http\Controllers\Controller;
use App\Http\Resources\InvoiceData;
use App\Models\Invoice;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use Illuminate\Http\JsonResponse;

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

    public function invoices(Ledger $ledger): JsonResponse
    {
        $accounts = LedgerAccount::query()->where('ledger_id', $ledger->id)->pluck('id');

        return response()->json([
            'data' => Invoice::query()->whereIn('ledger_account_id', $accounts)->with('receipt')->orderBy('invoiced_on')->orderBy('sort_order')->get()
                ->map(fn (Invoice $i) => InvoiceData::make($i)),
        ]);
    }
}
