<?php

namespace App\Http\Controllers;

use App\Finance\Excel\LedgerExporter;
use App\Finance\LedgerService;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class LedgerController extends Controller
{
    public function show(Ledger $ledger, LedgerService $service): Response
    {
        return Inertia::render('ledgers/show', [
            'ledger' => $ledger->only(['id', 'year', 'title']),
            'summary' => $service->summary($ledger),
            'accounts' => LedgerAccount::query()->where('ledger_id', $ledger->id)->with(['costCenter', 'account'])->get()
                ->sortBy(fn (LedgerAccount $a) => sprintf('%05d %s', $a->costCenter->sort_order, $a->account->code))
                ->map(fn (LedgerAccount $a) => ['id' => $a->id, 'number' => $a->number(), 'name' => $a->overview_label ?? $a->account->name, 'cost_center' => $a->costCenter->short_name])
                ->values(),
            'template' => $ledger->template?->only(['original_name', 'findings', 'created_at']),
            'has_budget' => $service->budgetTotals($ledger->year) !== [],
            'next_year_exists' => Ledger::query()->where('year', $ledger->year + 1)->exists(),
        ]);
    }

    public function export(Ledger $ledger): BinaryFileResponse|RedirectResponse
    {
        try {
            $file = (new LedgerExporter)->export($ledger);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return response()->download($file['path'], $file['filename'], [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public function rollover(Request $request, Ledger $ledger, LedgerService $service): RedirectResponse
    {
        $year = (int) $request->validate(['year' => ['required', 'integer', 'between:2000,2100']])['year'];
        try {
            $new = $service->rollover($ledger, $year);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('ledgers.show', $new)->with('success', "Rechnungskontrolle {$year} angelegt.");
    }

    public function applyBudget(Ledger $ledger, LedgerService $service): RedirectResponse
    {
        try {
            $count = $service->applyBudget($ledger);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Budget {$ledger->year} übernommen ({$count} Konten geändert).");
    }
}
