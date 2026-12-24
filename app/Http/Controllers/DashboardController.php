<?php

namespace App\Http\Controllers;

use App\Finance\DashboardService;
use App\Finance\LedgerService;
use App\Models\Budget;
use App\Models\Ledger;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    public function index(Request $request, LedgerService $ledgers, DashboardService $dashboard): Response
    {
        $ledgerList = Ledger::query()->orderByDesc('year')->get(['id', 'year', 'title']);
        $current = $ledgerList->firstWhere('year', $request->integer('jahr'))
            ?? $ledgerList->firstWhere('year', (int) now()->format('Y'))
            ?? $ledgerList->first();
        $data = null;
        if ($current !== null) {
            $summary = $ledgers->summary($current);
            $data = [
                'ledger' => $current->only(['id', 'year', 'title']),
                'summary' => $summary,
                'trend' => $dashboard->trend($current),
                'breakdown' => $dashboard->breakdown($summary),
            ];
        }

        return Inertia::render('dashboard', [
            'ledgers' => $ledgerList,
            'budgets' => Budget::query()->orderByDesc('year')->get(['id', 'year', 'title']),
            'current' => $data,
            'yearly' => $dashboard->years(),
            'commitments' => $dashboard->commitments(),
        ]);
    }
}
