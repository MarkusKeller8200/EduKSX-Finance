<?php

namespace App\Http\Controllers;

use App\Finance\CreditService;
use App\Models\CommitmentCredit;
use App\Models\CommitmentSupplement;
use App\Models\Invoice;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;

/** Verpflichtungskredite: Kontrolle, Zusatzkredite, Abrechnung (Gemeindegesetz §§106–112) */
final class CommitmentController extends Controller
{
    public function __construct(private readonly CreditService $service) {}

    public function index(): Response
    {
        return Inertia::render('commitments/index', [
            'credits' => CommitmentCredit::query()->orderBy('status')->orderBy('number')->get()
                ->map(fn (CommitmentCredit $c) => $this->data($c) + ['control' => $this->service->control($c)]),
        ]);
    }

    public function show(CommitmentCredit $commitment): Response
    {
        return Inertia::render('commitments/show', [
            'credit' => $this->data($commitment),
            'control' => $this->service->control($commitment),
            'supplements' => $commitment->supplements()->get()->map(fn (CommitmentSupplement $s) => [
                'id' => $s->id, 'amount_cents' => $s->amount_cents, 'decided_on' => $s->decided_on->toDateString(),
                'decided_by' => $s->decided_by, 'decision_ref' => $s->decision_ref, 'reason' => $s->reason, 'lock_version' => $s->lock_version,
            ]),
            'invoices' => $commitment->invoices()->with(['ledgerAccount.ledger', 'ledgerAccount.costCenter', 'ledgerAccount.account'])->get()
                ->map(fn (Invoice $i) => [
                    'id' => $i->id, 'invoiced_on' => $i->invoiced_on?->toDateString(), 'supplier' => $i->supplier, 'product' => $i->product,
                    'amount_cents' => $i->amount_cents, 'open_cents' => $i->openCents(), 'year' => $i->ledgerAccount->ledger->year,
                    'account' => $i->ledgerAccount->number(), 'url' => "/rechnungskontrolle/{$i->ledgerAccount->ledger_id}/konten/{$i->ledger_account_id}",
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        try {
            $credit = $this->service->createCommitment($data);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['number' => $e->getMessage()]);
        }

        return redirect("/verpflichtungskredite/{$credit->id}")->with('success', 'Verpflichtungskredit erfasst.');
    }

    public function update(Request $request, CommitmentCredit $commitment): RedirectResponse
    {
        $data = $this->validated($request);

        return $this->attempt(fn () => $this->service->updateCommitment($commitment, $data, $request->input('lock_version')), 'Verpflichtungskredit gespeichert.');
    }

    public function destroy(Request $request, CommitmentCredit $commitment): RedirectResponse
    {
        try {
            $this->service->deleteCommitment($commitment, $request->input('lock_version'));
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect('/verpflichtungskredite')->with('success', 'Verpflichtungskredit gelöscht.');
    }

    public function storeSupplement(Request $request, CommitmentCredit $commitment): RedirectResponse
    {
        $data = self::decision($request, $this->amount(...));

        return $this->attempt(fn () => $this->service->addSupplement($commitment, $data), 'Zusatzkredit erfasst.');
    }

    public function destroySupplement(Request $request, CommitmentSupplement $supplement): RedirectResponse
    {
        return $this->attempt(fn () => $this->service->deleteSupplement($supplement, $request->input('lock_version')), 'Zusatzkredit gelöscht.');
    }

    public function settle(Request $request, CommitmentCredit $commitment): RedirectResponse
    {
        $data = $request->validate([
            'settled_on' => ['required', 'date_format:Y-m-d'],
            'reason' => ['nullable', 'string', 'max:1000'],
            'lock_version' => ['nullable', 'integer'],
        ]);

        return $this->attempt(fn () => $this->service->settle($commitment, $data['settled_on'], $data['reason'] ?? null, $data['lock_version'] ?? null), 'Kredit abgerechnet.');
    }

    public function accept(Request $request, CommitmentCredit $commitment): RedirectResponse
    {
        $data = $request->validate([
            'accepted_on' => ['required', 'date_format:Y-m-d'],
            'accepted_by' => ['required', 'string', 'max:120'],
            'lock_version' => ['nullable', 'integer'],
        ]);

        return $this->attempt(fn () => $this->service->accept($commitment, $data['accepted_on'], $data['accepted_by'], $data['lock_version'] ?? null), 'Abnahme erfasst.');
    }

    public function reopen(Request $request, CommitmentCredit $commitment): RedirectResponse
    {
        return $this->attempt(fn () => $this->service->reopen($commitment, $request->input('lock_version')), 'Abrechnung wieder geöffnet.');
    }

    /**
     * Angaben zu einem Beschluss über einen zusätzlichen Kredit (Nachtrags- oder Zusatzkredit).
     *
     * @param  Closure(?string, string): ?int  $amount
     * @return array<string, mixed>
     */
    public static function decision(Request $request, Closure $amount): array
    {
        $data = $request->validate([
            'amount' => ['required', 'string', 'max:30'],
            'decided_on' => ['required', 'date_format:Y-m-d'],
            'decided_by' => ['required', 'string', 'max:120'],
            'decision_ref' => ['nullable', 'string', 'max:120'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        $cents = $amount($data['amount'], 'amount');
        if ($cents === null || $cents <= 0) {
            throw ValidationException::withMessages(['amount' => 'Der Betrag muss grösser als 0 sein.']);
        }
        unset($data['amount']);

        return ['amount_cents' => $cents] + $data;
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'number' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:200'],
            'credit_type' => ['required', 'in:object,framework'],
            'expense_kind' => ['required', 'in:new,tied'],
            'gross' => ['required', 'string', 'max:30'],
            'contributions' => ['nullable', 'string', 'max:30'],
            'prior_expense' => ['nullable', 'string', 'max:30'],
            'prior_income' => ['nullable', 'string', 'max:30'],
            'decided_on' => ['required', 'date_format:Y-m-d'],
            'decided_by' => ['required', 'string', 'max:120'],
            'decision_ref' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        foreach (['gross', 'contributions', 'prior_expense', 'prior_income'] as $field) {
            $cents = $this->amount($data[$field] ?? null, $field) ?? 0;
            if ($cents < 0 || ($field === 'gross' && $cents === 0)) {
                throw ValidationException::withMessages([$field => $field === 'gross' ? 'Der Kredit muss grösser als 0 sein.' : 'Der Betrag darf nicht negativ sein.']);
            }
            unset($data[$field]);
            $data[$field.'_cents'] = $cents;
        }
        if ($data['contributions_cents'] > $data['gross_cents']) {
            throw ValidationException::withMessages(['contributions' => 'Die Beiträge sind höher als der Kredit.']);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function data(CommitmentCredit $credit): array
    {
        return $credit->only([
            'id', 'number', 'name', 'credit_type', 'expense_kind', 'gross_cents', 'contributions_cents', 'prior_expense_cents',
            'prior_income_cents', 'decided_by', 'decision_ref', 'note', 'status', 'accepted_by', 'settlement_reason', 'lock_version',
        ]) + [
            'decided_on' => $credit->decided_on->toDateString(),
            'settled_on' => $credit->settled_on?->toDateString(),
            'accepted_on' => $credit->accepted_on?->toDateString(),
        ];
    }
}
