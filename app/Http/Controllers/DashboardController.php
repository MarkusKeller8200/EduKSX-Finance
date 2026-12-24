<?php

namespace App\Http\Controllers;

use App\Finance\LedgerService;
use App\Models\Budget;
use App\Models\Ledger;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    public function index(LedgerService $ledgers): Response
    {
        $ledgerList = Ledger::query()->orderByDesc('year')->get(['id', 'year', 'title']);
        $current = $ledgerList->firstWhere('year', (int) now()->format('Y')) ?? $ledgerList->first();

        return Inertia::render('dashboard', [
            'ledgers' => $ledgerList,
            'budgets' => Budget::query()->orderByDesc('year')->get(['id', 'year', 'title']),
            'current' => $current === null ? null : [
                'ledger' => $current->only(['id', 'year', 'title']),
                'summary' => $ledgers->summary(Ledger::query()->findOrFail($current->id)),
            ],
        ]);
    }
}
