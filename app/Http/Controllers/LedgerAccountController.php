<?php

namespace App\Http\Controllers;

use App\Finance\LedgerService;
use App\Http\Resources\InvoiceData;
use App\Models\Invoice;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class LedgerAccountController extends Controller
{
    public function show(Ledger $ledger, LedgerAccount $ledgerAccount): Response
    {
        abort_unless($ledgerAccount->ledger_id === $ledger->id, 404);
        $ledgerAccount->load(['costCenter', 'account', 'invoices.receipt']);
        $effective = (int) $ledgerAccount->invoices->sum('amount_cents');
        $planned = (int) $ledgerAccount->invoices->sum('planned_cents');

        return Inertia::render('ledger-accounts/show', [
            'ledger' => $ledger->only(['id', 'year', 'title']),
            'account' => [
                'id' => $ledgerAccount->id,
                'number' => $ledgerAccount->number(),
                'title' => $ledgerAccount->title,
                'name' => $ledgerAccount->overview_label ?? $ledgerAccount->account->name,
                'cost_center' => $ledgerAccount->costCenter->only(['id', 'code', 'name', 'short_name']),
                'budget_cents' => $ledgerAccount->budget_cents,
                'effective_cents' => $effective,
                'planned_cents' => $planned,
                'rest_cents' => ($ledgerAccount->budget_cents ?? 0) - $effective,
                'lock_version' => $ledgerAccount->lock_version,
            ],
            'invoices' => $ledgerAccount->invoices->map(fn ($i) => InvoiceData::make($i))->values(),
            // Konten mit gleicher Kontoart in anderen Kostenstellen – für die Aufteilung (z. B. 50:50)
            'split_targets' => LedgerAccount::query()->where('ledger_id', $ledger->id)->with(['costCenter', 'account'])->get()
                ->map(fn (LedgerAccount $a) => [
                    'id' => $a->id, 'number' => $a->number(), 'cost_center' => $a->costCenter->short_name,
                    'name' => $a->overview_label ?? $a->account->name, 'same_account' => $a->account_id === $ledgerAccount->account_id,
                ])->sortBy('number')->values(),
            'max_receipt_kb' => (int) config('finance.max_receipt_kb'),
            'suppliers' => Invoice::query()->whereNotNull('supplier')->distinct()->orderBy('supplier')->limit(300)->pluck('supplier'),
        ]);
    }

    public function update(Request $request, Ledger $ledger, LedgerAccount $ledgerAccount, LedgerService $service): RedirectResponse
    {
        abort_unless($ledgerAccount->ledger_id === $ledger->id, 404);
        $data = $request->validate([
            'budget' => ['nullable', 'string', 'max:30'],
            'lock_version' => ['nullable', 'integer'],
        ]);
        $service->updateBudget($ledgerAccount, Money::cents($data['budget'] ?? null), $data['lock_version'] ?? null);

        return back()->with('success', 'Budget gespeichert.');
    }
}
