<?php

namespace App\Http\Controllers;

use App\Enums\CreditState;
use App\Finance\Hrm2;
use App\Finance\LedgerService;
use App\Http\Resources\InvoiceData;
use App\Models\CommitmentCredit;
use App\Models\Invoice;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use App\Models\SupplementaryCredit;
use App\Support\Money;
use EduKSX\Core\Settings\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

final class LedgerAccountController extends Controller
{
    public function show(Ledger $ledger, LedgerAccount $ledgerAccount, LedgerService $service): Response
    {
        abort_unless($ledgerAccount->ledger_id === $ledger->id, 404);
        $ledgerAccount->load(['costCenter', 'account', 'invoices.receipt']);
        $effective = (int) $ledgerAccount->invoices->sum('amount_cents');
        $planned = (int) $ledgerAccount->invoices->sum('planned_cents');
        $open = (int) $ledgerAccount->invoices->sum(fn (Invoice $i) => $i->openCents());
        $credits = $ledgerAccount->supplementaryCredits()->orderBy('decided_on')->get();
        $credit = ($ledgerAccount->budget_cents ?? 0) + (int) $credits->sum('amount_cents');
        $code = $ledgerAccount->account->code;
        $income = Hrm2::isIncome($code);
        $state = $income ? CreditState::Income : CreditState::of($credit, $effective + $open, LedgerService::warnPercent());
        $threshold = app(Settings::class)->int('finance.capitalization_threshold_chf') * 100;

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
                'supplement_cents' => $credit - ($ledgerAccount->budget_cents ?? 0),
                'credit_cents' => $credit,
                'open_cents' => $open,
                'available_cents' => $credit - $effective - $open,
                'state' => $state->value,
                'state_label' => $state->label(),
                'overrun_reason' => $ledgerAccount->overrun_reason,
                'is_income' => $income,
                'account_group' => Hrm2::groupCode($code).' '.Hrm2::groupName($code),
                'function' => $ledgerAccount->costCenter->function_code === null ? null
                    : $ledgerAccount->costCenter->function_code.' '.Hrm2::functionName($ledgerAccount->costCenter->function_code),
            ],
            'budget_approved' => $service->budgetApproved($ledger->year),
            'supplementary_credits' => $credits->map(fn (SupplementaryCredit $c) => [
                'id' => $c->id, 'amount_cents' => $c->amount_cents, 'decided_on' => $c->decided_on->toDateString(),
                'decided_by' => $c->decided_by, 'decision_ref' => $c->decision_ref, 'reason' => $c->reason, 'lock_version' => $c->lock_version,
            ])->values(),
            'commitments' => CommitmentCredit::query()->orderBy('number')->get()
                ->map(fn (CommitmentCredit $c) => ['id' => $c->id, 'number' => $c->number, 'name' => $c->name, 'open' => $c->status === 'open'])->values(),
            'invoices' => $ledgerAccount->invoices->map(fn (Invoice $i) => InvoiceData::make($i) + [
                'hint' => Hrm2::capitalizationHint($code, $i->amount_cents ?? $i->planned_cents, $threshold),
            ])->values(),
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
        try {
            $cents = Money::cents($data['budget'] ?? null);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['budget' => $e->getMessage()]);
        }

        return $this->attempt(fn () => $service->updateBudget($ledgerAccount, $cents, $data['lock_version'] ?? null), 'Budget gespeichert.');
    }

    public function destroy(Ledger $ledger, LedgerAccount $ledgerAccount, LedgerService $service): RedirectResponse
    {
        abort_unless($ledgerAccount->ledger_id === $ledger->id, 404);
        $number = $ledgerAccount->number();
        try {
            $service->deleteAccount($ledgerAccount);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('ledgers.show', $ledger)->with('success', "Konto {$number} gelöscht.");
    }

    public function overrun(Request $request, Ledger $ledger, LedgerAccount $ledgerAccount, LedgerService $service): RedirectResponse
    {
        abort_unless($ledgerAccount->ledger_id === $ledger->id, 404);
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000'], 'lock_version' => ['nullable', 'integer']]);

        return $this->attempt(fn () => $service->updateOverrunReason($ledgerAccount, $data['reason'] ?? null, $data['lock_version'] ?? null), 'Begründung gespeichert.');
    }
}
