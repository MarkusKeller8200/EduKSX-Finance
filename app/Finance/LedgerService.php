<?php

namespace App\Finance;

use App\Enums\BudgetStatus;
use App\Enums\CreditState;
use App\Finance\Excel\LedgerLayout;
use App\Models\Account;
use App\Models\Budget;
use App\Models\BudgetPositionAmount;
use App\Models\CostCenter;
use App\Models\Invoice;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use App\Workbook\XlsxWorkbook;
use Carbon\CarbonImmutable;
use EduKSX\Core\Settings\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Rechnungskontrolle: Rechnungen erfassen, ändern, löschen, auf Kostenstellen aufteilen; Übersicht mit Restbetrag
 * und Hochrechnung; neues Jahr aus einem bestehenden anlegen. Einziger Schreibweg für Rechnungen (A7).
 */
final class LedgerService
{
    /** Felder einer Rechnung, die aus Formular oder API übernommen werden. */
    public const FIELDS = [
        'invoiced_on', 'supplier', 'invoice_number', 'product', 'amount_cents', 'planned_cents', 'is_credit_card',
        'initials', 'decision', 'note', 'inventory_ref', 'receipt_name', 'receipt_url', 'receipt_id', 'commitment_credit_id',
    ];

    public function __construct(private readonly ReceiptService $receipts = new ReceiptService) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createInvoice(LedgerAccount $account, array $data): Invoice
    {
        return DB::transaction(function () use ($account, $data) {
            $this->credits()->assertAssignable(self::creditId($data));
            $max = (int) Invoice::query()->where('ledger_account_id', $account->id)->max('sort_order');

            return Invoice::query()->create(self::only($data) + ['ledger_account_id' => $account->id, 'sort_order' => $max + 1]);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateInvoice(Invoice $invoice, array $data, mixed $lockVersion = null): Invoice
    {
        return DB::transaction(function () use ($invoice, $data, $lockVersion) {
            $invoice->assertLockVersion($lockVersion);
            $this->credits()->assertAssignable(self::creditId($data), $invoice->commitment_credit_id);
            $previous = $invoice->receipt_id;
            $invoice->fill(self::only($data))->save();
            if ($previous !== $invoice->receipt_id) {
                $this->receipts->deleteIfUnused($previous);
            }

            return $invoice;
        });
    }

    public function deleteInvoice(Invoice $invoice, mixed $lockVersion = null): void
    {
        DB::transaction(function () use ($invoice, $lockVersion) {
            $invoice->assertLockVersion($lockVersion);
            $this->credits()->assertAssignable(null, $invoice->commitment_credit_id);
            $receipt = $invoice->receipt_id;
            $invoice->delete();
            $this->receipts->deleteIfUnused($receipt);
        });
    }

    /** Konto anlegen, das die Excel-Vorlage noch nicht hat; der Export ergänzt Blatt und Zeile der Übersicht. */
    public function createAccount(Ledger $ledger, CostCenter $center, string $code, ?string $name, ?int $budgetCents): LedgerAccount
    {
        $nature = explode('.', $code)[0];
        if (preg_match('/^[3-6]\d{3}\.\d{2}$/', $code) !== 1 || ! isset(Hrm2::GROUPS[Hrm2::groupCode($code)])) {
            throw new InvalidArgumentException('Das Sachkonto braucht die Form 3104.00 und eine Sachgruppe nach HRM2.');
        }
        if ($budgetCents !== null && $this->budgetApproved($ledger->year)) {
            throw new InvalidArgumentException('Das Budget ist beschlossen. Das Konto ohne Budget anlegen und den Kredit als Nachtragskredit erfassen.');
        }
        // Ein Blatt der Excel-Datei steht für Kostenstelle und vierstelliges Sachkonto
        $taken = LedgerAccount::query()->where('ledger_id', $ledger->id)->where('cost_center_id', $center->id)
            ->whereHas('account', fn (Builder $q) => $q->where('code', 'like', $nature.'.%'))->with('account')->first();
        if ($taken !== null) {
            throw new InvalidArgumentException("Das Konto {$center->code}.{$taken->account->code} besteht bereits. Je Kostenstelle gibt es ein Konto pro vierstelligem Sachkonto.");
        }

        return DB::transaction(function () use ($ledger, $center, $code, $name, $budgetCents) {
            $name = trim((string) $name);
            $account = Account::query()->where('code', $code)->first();
            if ($account === null && $name === '') {
                throw new InvalidArgumentException("Das Sachkonto {$code} ist neu. Bitte eine Bezeichnung angeben.");
            }
            $account ??= Account::query()->create(['code' => $code, 'name' => $name]);
            $label = $name === '' ? $account->name : $name;

            return LedgerAccount::query()->create([
                'ledger_id' => $ledger->id, 'cost_center_id' => $center->id, 'account_id' => $account->id,
                'title' => "{$center->short_name} - {$label}", 'overview_label' => $label, 'budget_cents' => $budgetCents,
            ]);
        });
    }

    /** Versehentlich angelegtes Konto löschen. Konten der Excel-Vorlage bleiben, sonst stünden sie weiter im Export. */
    public function deleteAccount(LedgerAccount $account): void
    {
        if ($account->invoiceRecords()->exists() || $account->supplementaryCredits()->exists()) {
            throw new InvalidArgumentException('Das Konto hat Rechnungen oder Nachtragskredite und lässt sich nicht löschen.');
        }
        $template = Ledger::query()->findOrFail($account->ledger_id)->template;
        if ($template !== null) {
            $path = Storage::disk((string) config('finance.disk'))->path($template->storage_path);
            if (is_file($path) && isset(LedgerLayout::read(XlsxWorkbook::open($path))->sheets[$account->sheetName()])) {
                throw new InvalidArgumentException('Das Konto steht in der Excel-Vorlage und lässt sich nicht löschen.');
            }
        }
        $account->delete();
    }

    public function updateBudget(LedgerAccount $account, ?int $budgetCents, mixed $lockVersion = null): LedgerAccount
    {
        return DB::transaction(function () use ($account, $budgetCents, $lockVersion) {
            $account->assertLockVersion($lockVersion);
            if ($budgetCents !== $account->budget_cents && $this->budgetApproved(Ledger::query()->findOrFail($account->ledger_id)->year)) {
                throw new InvalidArgumentException('Das Budget ist beschlossen. Änderungen brauchen einen Nachtragskredit.');
            }
            $account->update(['budget_cents' => $budgetCents]);

            return $account;
        });
    }

    /** Begründung einer Kreditüberschreitung festhalten oder entfernen (Gemeindegesetz §116). */
    public function updateOverrunReason(LedgerAccount $account, ?string $reason, mixed $lockVersion = null): LedgerAccount
    {
        return DB::transaction(function () use ($account, $reason, $lockVersion) {
            $account->assertLockVersion($lockVersion);
            $reason = trim((string) $reason);
            $account->update(['overrun_reason' => $reason === '' ? null : $reason]);

            return $account;
        });
    }

    /** Ist das Budget des Jahres beschlossen? Dann sind die Budgetkredite fest. */
    public function budgetApproved(int $year): bool
    {
        return Budget::query()->where('year', $year)->where('status', BudgetStatus::Approved->value)->exists();
    }

    /** Warnschwelle der Kostenkontrolle in Prozent des Kredits (Einstellung). */
    public static function warnPercent(): int
    {
        return app(Settings::class)->int('finance.warn_percent');
    }

    /**
     * Rechnung auf mehrere Konten aufteilen (z. B. 50:50 auf zwei Schulhäuser). Der Gesamtbetrag wird nach Anteilen in Rappen
     * verteilt; Rundungsrest geht an das erste Konto. Alle Teile tragen dieselbe split_group_id.
     *
     * @param  array<string, mixed>  $data  Felder der Rechnung, amount_cents = Gesamtbetrag
     * @param  array<string, int|float>  $shares  ledger_account_id → Anteil (beliebige Gewichte, z. B. 1:1 oder 60:40)
     * @return list<Invoice>
     */
    public function createSplitInvoice(Ledger $ledger, array $data, array $shares): array
    {
        $shares = array_filter($shares, fn ($w) => $w > 0);
        if (count($shares) < 2) {
            throw new InvalidArgumentException('Für eine Aufteilung braucht es mindestens zwei Konten.');
        }
        $accounts = LedgerAccount::query()->where('ledger_id', $ledger->id)->whereIn('id', array_keys($shares))->get()->keyBy('id');
        if ($accounts->count() !== count($shares)) {
            throw new InvalidArgumentException('Ein Konto gehört nicht zu dieser Rechnungskontrolle.');
        }
        $total = (int) ($data['amount_cents'] ?? 0);
        $parts = self::distribute($total, $shares);
        $group = (string) Str::uuid7();
        $note = trim((string) ($data['note'] ?? ''));
        $weights = array_sum($shares);
        $ratio = implode(':', array_map(fn ($w) => (string) round($w / $weights * 100, 1), $shares));
        $splitNote = sprintf('Totalbetrag Rechnung CHF %s – aufgeteilt %s', number_format($total / 100, 2, '.', "'"), $ratio);

        return DB::transaction(function () use ($accounts, $data, $parts, $group, $note, $splitNote) {
            $out = [];
            foreach ($parts as $accountId => $cents) {
                $target = $accounts->get($accountId) ?? throw new InvalidArgumentException('Konto fehlt.');
                $invoice = $this->createInvoice($target, ['amount_cents' => $cents, 'note' => $note !== '' ? $note.' · '.$splitNote : $splitNote] + $data);
                $invoice->split_group_id = $group;
                $invoice->save();
                $out[] = $invoice;
            }

            return $out;
        });
    }

    /**
     * @param  array<string, int|float>  $shares
     * @return array<string, int>
     */
    public static function distribute(int $total, array $shares): array
    {
        $sum = array_sum($shares);
        $parts = [];
        foreach ($shares as $key => $weight) {
            $parts[$key] = intdiv($total * (int) round($weight * 1000), (int) round($sum * 1000));
        }
        $rest = $total - array_sum($parts);
        $first = array_key_first($parts);
        if ($first !== null) {
            $parts[$first] += $rest;
        }

        return $parts;
    }

    /**
     * Übersicht wie im Blatt «Übersicht»: je Konto Budget, effektive und geplante Ausgaben, Restbetrag, Ausschöpfung.
     * Dazu die Kreditkontrolle nach HRM2: Kredit (Budget und Nachtragskredite), offene Verpflichtungen, verfügbar;
     * gesamthaft eine Hochrechnung auf das Jahresende (lineare Fortschreibung der bisherigen Ausgaben). Ertragskonten
     * stehen in der Liste, zählen aber nicht zu den Ausgabentotalen (Bruttodarstellung); ihr Total steht in `income`.
     *
     * @return array{groups: list<array<string, mixed>>, income: array{budget_cents: int, effective_cents: int}|null, totals: array<string, int|float|null>, forecast: array<string, int|float|string>}
     */
    public function summary(Ledger $ledger, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::now();
        $accounts = LedgerAccount::query()->where('ledger_id', $ledger->id)
            ->with(['costCenter', 'account'])
            ->withSum('invoiceRecords as effective_cents', 'amount_cents')
            ->withSum('invoiceRecords as planned_sum_cents', 'planned_cents')
            ->withSum(['invoiceRecords as open_cents' => fn (Builder $q) => $q->whereNull('amount_cents')], 'planned_cents')
            ->withSum('supplementaryCredits as supplement_cents', 'amount_cents')
            ->withCount('invoiceRecords as invoices_count')
            ->get();

        /** @var Collection<string, Collection<int, LedgerAccount>> $grouped */
        $grouped = $accounts->sortBy(fn (LedgerAccount $a) => sprintf('%05d %s', $a->costCenter->sort_order, $a->account->code))
            ->groupBy('cost_center_id');
        $groups = [];
        $income = null;
        $warn = self::warnPercent();
        $totalSupplement = 0;
        $totalOpen = 0;
        $totalBudget = 0;
        $totalEffective = 0;
        $totalPlanned = 0;
        foreach ($grouped as $list) {
            $center = $list->first()?->costCenter;
            $rows = [];
            $budget = 0;
            $effective = 0;
            $planned = 0;
            $supplement = 0;
            $open = 0;
            foreach ($list as $account) {
                $eff = (int) $account->getAttribute('effective_cents');
                $plan = (int) $account->getAttribute('planned_sum_cents');
                $extra = (int) $account->getAttribute('supplement_cents');
                $pending = (int) $account->getAttribute('open_cents');
                $credit = ($account->budget_cents ?? 0) + $extra;
                $code = $account->account->code;
                $state = Hrm2::isIncome($code) ? CreditState::Income : CreditState::of($credit, $eff + $pending, $warn);
                $rows[] = [
                    'supplement_cents' => $extra,
                    'credit_cents' => $credit,
                    'open_cents' => $pending,
                    'available_cents' => $credit - $eff - $pending,
                    'state' => $state->value,
                    'state_label' => $state->label(),
                    'overrun_reason' => $account->overrun_reason,
                    'account_group' => Hrm2::groupCode($code),
                    'account_group_name' => Hrm2::groupName($code),
                    'id' => $account->id,
                    'number' => $account->number(),
                    'name' => $account->overview_label ?? $account->account->name,
                    'title' => $account->title,
                    'budget_cents' => $account->budget_cents,
                    'effective_cents' => $eff,
                    'planned_cents' => $plan,
                    'rest_cents' => ($account->budget_cents ?? 0) - $eff,
                    'usage' => $account->budget_cents ? round($eff / $account->budget_cents, 4) : null,
                    'invoice_count' => (int) $account->getAttribute('invoices_count'),
                ];
                if ($state === CreditState::Income) {
                    $income ??= ['budget_cents' => 0, 'effective_cents' => 0];
                    $income['budget_cents'] += $account->budget_cents ?? 0;
                    $income['effective_cents'] += $eff;

                    continue;
                }
                $budget += $account->budget_cents ?? 0;
                $effective += $eff;
                $planned += $plan;
                $supplement += $extra;
                $open += $pending;
            }
            $groups[] = [
                'cost_center' => ['id' => $center?->id, 'code' => $center?->code, 'name' => $center?->name, 'short_name' => $center?->short_name, 'location' => $center?->location],
                'accounts' => $rows,
                'budget_cents' => $budget,
                'effective_cents' => $effective,
                'planned_cents' => $planned,
                'rest_cents' => $budget - $effective,
                'supplement_cents' => $supplement,
                'open_cents' => $open,
                'available_cents' => $budget + $supplement - $effective - $open,
            ];
            $totalSupplement += $supplement;
            $totalOpen += $open;
            $totalBudget += $budget;
            $totalEffective += $effective;
            $totalPlanned += $planned;
        }

        $start = new CarbonImmutable("{$ledger->year}-01-01");
        $end = new CarbonImmutable("{$ledger->year}-12-31");
        $daysInYear = (int) $start->diffInDays($end) + 1;
        $elapsed = $today->lessThan($start) ? 0 : ($today->greaterThan($end) ? $daysInYear : (int) $start->diffInDays($today) + 1);
        $perDay = $elapsed > 0 ? $totalEffective / $elapsed : 0.0;
        $projected = (int) round($totalEffective + $perDay * ($daysInYear - $elapsed));

        return [
            'groups' => $groups,
            'income' => $income,
            'totals' => [
                'budget_cents' => $totalBudget,
                'effective_cents' => $totalEffective,
                'planned_cents' => $totalPlanned,
                'rest_cents' => $totalBudget - $totalEffective,
                'usage' => $totalBudget ? round($totalEffective / $totalBudget, 4) : null,
                'supplement_cents' => $totalSupplement,
                'credit_cents' => $totalBudget + $totalSupplement,
                'open_cents' => $totalOpen,
                'available_cents' => $totalBudget + $totalSupplement - $totalEffective - $totalOpen,
            ],
            'forecast' => [
                'as_of' => $today->toDateString(),
                'days_elapsed' => $elapsed,
                'days_in_year' => $daysInYear,
                'budget_per_day_cents' => (int) round($totalBudget / $daysInYear),
                'spent_per_day_cents' => (int) round($perDay),
                'remaining_per_day_cents' => $daysInYear - $elapsed > 0 ? (int) round(($totalBudget - $totalEffective) / ($daysInYear - $elapsed)) : 0,
                'projected_cents' => $projected,
                'projected_saving_cents' => $totalBudget - $projected,
            ],
        ];
    }

    /**
     * Neues Jahr anlegen: gleiche Konten und Excel-Vorlage, ohne Rechnungen; Budget je Konto aus dem Budget des neuen
     * Jahres (falls vorhanden), sonst leer.
     */
    public function rollover(Ledger $from, int $year): Ledger
    {
        if (Ledger::query()->where('year', $year)->exists()) {
            throw new InvalidArgumentException("Die Rechnungskontrolle {$year} besteht bereits.");
        }

        return DB::transaction(function () use ($from, $year) {
            $ledger = Ledger::query()->create([
                'year' => $year,
                'title' => "Rechnungskontrolle {$year}",
                'workbook_template_id' => $from->workbook_template_id,
            ]);
            $budgets = $this->budgetTotals($year);
            foreach (LedgerAccount::query()->where('ledger_id', $from->id)->get() as $account) {
                LedgerAccount::query()->create([
                    'ledger_id' => $ledger->id,
                    'cost_center_id' => $account->cost_center_id,
                    'account_id' => $account->account_id,
                    'title' => $account->title,
                    'overview_label' => $account->overview_label,
                    'budget_cents' => $budgets[$account->cost_center_id.'|'.$account->account_id] ?? null,
                ]);
            }

            return $ledger;
        });
    }

    /**
     * Budget des Jahres in die Konten der Rechnungskontrolle übernehmen.
     *
     * @return int Anzahl geänderter Konten
     */
    public function applyBudget(Ledger $ledger): int
    {
        $totals = $this->budgetTotals($ledger->year);
        if ($totals === []) {
            throw new InvalidArgumentException("Für {$ledger->year} ist kein Budget erfasst.");
        }

        return DB::transaction(function () use ($ledger, $totals) {
            $changed = 0;
            foreach (LedgerAccount::query()->where('ledger_id', $ledger->id)->get() as $account) {
                $value = $totals[$account->cost_center_id.'|'.$account->account_id] ?? null;
                if ($value !== null && $value !== $account->budget_cents) {
                    $account->update(['budget_cents' => $value]);
                    $changed++;
                }
            }

            return $changed;
        });
    }

    /**
     * Budget je Kostenstelle und Sachkonto (Summe der Positionen) für ein Jahr.
     *
     * @return array<string, int> "cost_center_id|account_id" → Rappen
     */
    public function budgetTotals(int $year): array
    {
        $budget = Budget::query()->where('year', $year)->first();
        if ($budget === null) {
            return [];
        }
        $rows = BudgetPositionAmount::query()
            ->join('budget_positions', 'budget_positions.id', '=', 'budget_position_amounts.budget_position_id')
            ->where('budget_positions.budget_id', $budget->id)
            ->groupBy('budget_position_amounts.cost_center_id', 'budget_positions.account_id')
            ->selectRaw('budget_position_amounts.cost_center_id as cost_center_id, budget_positions.account_id as account_id, sum(budget_position_amounts.amount_cents) as total')
            ->get();
        $out = [];
        foreach ($rows as $row) {
            $out[$row->getAttribute('cost_center_id').'|'.$row->getAttribute('account_id')] = (int) $row->getAttribute('total');
        }

        return $out;
    }

    private function credits(): CreditService
    {
        return new CreditService;
    }

    /** @param  array<string, mixed>  $data */
    private static function creditId(array $data): ?string
    {
        $id = $data['commitment_credit_id'] ?? null;

        return is_string($id) && $id !== '' ? $id : null;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function only(array $data): array
    {
        $out = array_intersect_key($data, array_flip(self::FIELDS));
        foreach ($out as $key => $value) {
            if (is_string($value)) {
                $value = trim($value);
                $out[$key] = $value === '' ? null : $value;
            }
        }
        if (array_key_exists('is_credit_card', $out)) {
            $out['is_credit_card'] = (bool) $out['is_credit_card'];
        }

        return $out;
    }
}
