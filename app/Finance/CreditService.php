<?php

namespace App\Finance;

use App\Enums\CreditState;
use App\Models\CommitmentCredit;
use App\Models\CommitmentSupplement;
use App\Models\Invoice;
use App\Models\LedgerAccount;
use App\Models\SupplementaryCredit;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Kreditrecht nach Gemeindegesetz Kanton Zürich: Nachtragskredite zu Budgetkrediten (§115) sowie Verpflichtungskredite
 * mit Zusatzkrediten, Kontrolle und Abrechnung (§§106–112). Einziger Schreibweg für diese Daten (A7).
 */
final class CreditService
{
    /** @param  array<string, mixed>  $data */
    public function addSupplementaryCredit(LedgerAccount $account, array $data): SupplementaryCredit
    {
        if (Hrm2::isIncome($account->account->code)) {
            throw new InvalidArgumentException('Nachtragskredite gibt es nur für Ausgaben, nicht für Ertragskonten.');
        }

        return DB::transaction(fn () => SupplementaryCredit::query()->create(self::decision($data) + ['ledger_account_id' => $account->id]));
    }

    public function deleteSupplementaryCredit(SupplementaryCredit $credit, mixed $lockVersion = null): void
    {
        DB::transaction(function () use ($credit, $lockVersion) {
            $credit->assertLockVersion($lockVersion);
            $credit->delete();
        });
    }

    /** @param  array<string, mixed>  $data */
    public function createCommitment(array $data): CommitmentCredit
    {
        return DB::transaction(function () use ($data) {
            $this->assertNumberFree((string) $data['number']);

            return CommitmentCredit::query()->create($data);
        });
    }

    /** @param  array<string, mixed>  $data */
    public function updateCommitment(CommitmentCredit $credit, array $data, mixed $lockVersion = null): CommitmentCredit
    {
        return DB::transaction(function () use ($credit, $data, $lockVersion) {
            $credit->assertLockVersion($lockVersion);
            $this->assertOpen($credit);
            $this->assertNumberFree((string) ($data['number'] ?? $credit->number), $credit->id);
            $credit->update($data);

            return $credit;
        });
    }

    public function deleteCommitment(CommitmentCredit $credit, mixed $lockVersion = null): void
    {
        DB::transaction(function () use ($credit, $lockVersion) {
            $credit->assertLockVersion($lockVersion);
            $this->assertOpen($credit);
            if (Invoice::query()->where('commitment_credit_id', $credit->id)->exists()) {
                throw new InvalidArgumentException('Diesem Kredit sind Rechnungen zugeordnet. Er lässt sich nicht löschen.');
            }
            foreach ($credit->supplements()->get() as $supplement) {
                $supplement->delete();
            }
            $credit->delete();
        });
    }

    /** @param  array<string, mixed>  $data */
    public function addSupplement(CommitmentCredit $credit, array $data): CommitmentSupplement
    {
        $this->assertOpen($credit);

        return DB::transaction(fn () => CommitmentSupplement::query()->create(self::decision($data) + ['commitment_credit_id' => $credit->id]));
    }

    public function deleteSupplement(CommitmentSupplement $supplement, mixed $lockVersion = null): void
    {
        DB::transaction(function () use ($supplement, $lockVersion) {
            $supplement->assertLockVersion($lockVersion);
            $this->assertOpen(CommitmentCredit::query()->findOrFail($supplement->commitment_credit_id));
            $supplement->delete();
        });
    }

    /**
     * Kredit abrechnen (§112). Offene Verpflichtungen müssen erledigt sein; eine Überschreitung braucht eine Begründung.
     */
    public function settle(CommitmentCredit $credit, string $settledOn, ?string $reason, mixed $lockVersion = null): CommitmentCredit
    {
        return DB::transaction(function () use ($credit, $settledOn, $reason, $lockVersion) {
            $credit->assertLockVersion($lockVersion);
            $this->assertOpen($credit);
            $control = $this->control($credit);
            if ($control['open_cents'] !== 0) {
                throw new InvalidArgumentException('Es gibt noch offene Verpflichtungen. Zuerst die Rechnungsbeträge erfassen oder die Einträge löschen.');
            }
            $reason = trim((string) $reason);
            if ($control['available_cents'] < 0 && $reason === '') {
                throw new InvalidArgumentException('Der Kredit ist überschritten. Bitte die Abweichung begründen.');
            }
            $credit->update(['status' => 'settled', 'settled_on' => $settledOn, 'settlement_reason' => $reason === '' ? null : $reason]);

            return $credit;
        });
    }

    /** Abnahme der Abrechnung durch das zuständige Organ. */
    public function accept(CommitmentCredit $credit, string $acceptedOn, string $acceptedBy, mixed $lockVersion = null): CommitmentCredit
    {
        return DB::transaction(function () use ($credit, $acceptedOn, $acceptedBy, $lockVersion) {
            $credit->assertLockVersion($lockVersion);
            if ($credit->status !== 'settled') {
                throw new InvalidArgumentException('Zuerst den Kredit abrechnen.');
            }
            if ($credit->settled_on !== null && $acceptedOn < $credit->settled_on->toDateString()) {
                throw new InvalidArgumentException('Die Abnahme liegt vor der Abrechnung.');
            }
            $credit->update(['accepted_on' => $acceptedOn, 'accepted_by' => trim($acceptedBy)]);

            return $credit;
        });
    }

    /** Abrechnung wieder öffnen, solange sie nicht abgenommen ist. */
    public function reopen(CommitmentCredit $credit, mixed $lockVersion = null): CommitmentCredit
    {
        return DB::transaction(function () use ($credit, $lockVersion) {
            $credit->assertLockVersion($lockVersion);
            if ($credit->status !== 'settled' || $credit->accepted_on !== null) {
                throw new InvalidArgumentException('Nur eine Abrechnung ohne Abnahme lässt sich wieder öffnen.');
            }
            $credit->update(['status' => 'open', 'settled_on' => null, 'settlement_reason' => null]);

            return $credit;
        });
    }

    /** Darf eine Rechnung diesem Kredit zugeordnet werden (oder von ihm weg)? */
    public function assertAssignable(?string $newId, ?string $currentId = null): void
    {
        foreach (array_unique(array_filter([$newId, $currentId])) as $id) {
            $credit = CommitmentCredit::query()->find($id);
            if ($credit === null) {
                throw new InvalidArgumentException('Der Verpflichtungskredit besteht nicht.');
            }
            $this->assertOpen($credit);
        }
    }

    /**
     * Kreditkontrolle (§112): Kreditsumme, bisherige und laufende Ausgaben und Einnahmen, offene Verpflichtungen,
     * verfügbar, Abweichung. Der Kredit gilt brutto: Einnahmen und Beiträge Dritter erhöhen ihn nicht.
     *
     * @return array{supplements_cents: int, limit_cents: int, net_limit_cents: int, expense_cents: int, income_cents: int, net_expense_cents: int, open_cents: int, available_cents: int, usage: float|null, state: string, state_label: string, years: list<array{year: int, expense_cents: int, income_cents: int, open_cents: int}>}
     */
    public function control(CommitmentCredit $credit): array
    {
        $supplements = (int) $credit->supplements()->sum('amount_cents');
        $invoices = Invoice::query()->where('commitment_credit_id', $credit->id)->with(['ledgerAccount.account', 'ledgerAccount.ledger'])->get();
        /** @var array<int, array{year: int, expense_cents: int, income_cents: int, open_cents: int}> $years */
        $years = [];
        foreach ($invoices as $invoice) {
            $year = $invoice->ledgerAccount->ledger->year;
            $years[$year] ??= ['year' => $year, 'expense_cents' => 0, 'income_cents' => 0, 'open_cents' => 0];
            if (Hrm2::isIncome($invoice->ledgerAccount->account->code)) {
                $years[$year]['income_cents'] += (int) $invoice->amount_cents;
            } else {
                $years[$year]['expense_cents'] += (int) $invoice->amount_cents;
                $years[$year]['open_cents'] += $invoice->openCents();
            }
        }
        ksort($years);
        $years = array_values($years);
        $limit = $credit->gross_cents + $supplements;
        $expense = $credit->prior_expense_cents + array_sum(array_column($years, 'expense_cents'));
        $income = $credit->prior_income_cents + array_sum(array_column($years, 'income_cents'));
        $open = array_sum(array_column($years, 'open_cents'));
        $state = CreditState::of($limit, $expense + $open, LedgerService::warnPercent());

        return [
            'supplements_cents' => $supplements,
            'limit_cents' => $limit,
            'net_limit_cents' => $limit - $credit->contributions_cents,
            'expense_cents' => $expense,
            'income_cents' => $income,
            'net_expense_cents' => $expense - $income,
            'open_cents' => $open,
            'available_cents' => $limit - $expense - $open,
            'usage' => $limit > 0 ? round(($expense + $open) / $limit, 4) : null,
            'state' => $state->value,
            'state_label' => $state->label(),
            'years' => $years,
        ];
    }

    private function assertOpen(CommitmentCredit $credit): void
    {
        if ($credit->status !== 'open') {
            throw new InvalidArgumentException("Der Verpflichtungskredit «{$credit->name}» ist abgerechnet und gesperrt.");
        }
    }

    private function assertNumberFree(string $number, ?string $exceptId = null): void
    {
        $exists = CommitmentCredit::query()->where('number', $number)
            ->when($exceptId !== null, fn ($q) => $q->where('id', '!=', $exceptId))->exists();
        if ($exists) {
            throw new InvalidArgumentException("Die Kreditnummer «{$number}» ist schon vergeben.");
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function decision(array $data): array
    {
        return array_intersect_key($data, array_flip(['amount_cents', 'decided_on', 'decided_by', 'decision_ref', 'reason']));
    }
}
