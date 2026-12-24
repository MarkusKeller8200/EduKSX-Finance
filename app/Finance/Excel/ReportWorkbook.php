<?php

namespace App\Finance\Excel;

use App\Finance\CreditService;
use App\Finance\ReportService;
use App\Models\CommitmentCredit;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use App\Models\SupplementaryCredit;
use App\Workbook\PlainXlsx;

/** Auswertung nach HRM2 als Excel: je Gliederung ein Blatt, dazu Nachtragskredite und Verpflichtungskreditkontrolle. */
final class ReportWorkbook
{
    public function __construct(private readonly ReportService $reports, private readonly CreditService $credits) {}

    public function build(Ledger $ledger): string
    {
        $file = new PlainXlsx;
        $year = $ledger->year;
        $amounts = ["Budget {$year}", 'Nachtragskredite', 'Kredit', "Ist {$year}", 'Offene Verpflichtungen', 'Verfügbar', 'Ist '.($year - 1)];
        foreach (ReportService::DIMENSIONS as $key => $label) {
            $report = $this->reports->report($ledger, $key);
            $rows = [];
            foreach ($report['sections'] as $section) {
                foreach ($section['groups'] as $group) {
                    foreach ($group['rows'] as $row) {
                        $rows[] = ['cells' => [$section['label'], $group['label'], $row['number'], $row['name'], ...self::amounts($row)], 'bold' => false];
                    }
                    $rows[] = ['cells' => [$section['label'], 'Total '.$group['label'], null, null, ...self::amounts($group)], 'bold' => true];
                }
                $rows[] = ['cells' => ['Total '.$section['label'], null, null, null, ...self::amounts($section)], 'bold' => true];
            }
            foreach ($report['totals'] as $total) {
                $rows[] = ['cells' => [(string) $total['label'], null, null, null, ...self::amounts($total)], 'bold' => true];
            }
            $file->sheet($label, ['Rechnung', rtrim($label, 'n'), 'Konto', 'Bezeichnung', ...$amounts], $rows);
        }

        $supplements = [];
        $accounts = LedgerAccount::query()->where('ledger_id', $ledger->id)->with(['costCenter', 'account'])->get()->keyBy('id');
        foreach (SupplementaryCredit::query()->whereIn('ledger_account_id', $accounts->keys())->orderBy('decided_on')->get() as $credit) {
            $account = $accounts->get($credit->ledger_account_id);
            $supplements[] = ['cells' => [$account?->number(), $account?->title, $credit->decided_on->format('d.m.Y'), $credit->decided_by, $credit->decision_ref, $credit->reason, $credit->amount_cents / 100], 'bold' => false];
        }
        $file->sheet('Nachtragskredite', ['Konto', 'Bezeichnung', 'Beschluss vom', 'Organ', 'Beschluss-Nr.', 'Begründung', 'Betrag'], $supplements);

        $commitments = [];
        foreach (CommitmentCredit::query()->orderBy('number')->get() as $credit) {
            $c = $this->credits->control($credit);
            $commitments[] = ['cells' => [
                $credit->number, $credit->name, $credit->credit_type === 'framework' ? 'Rahmenkredit' : 'Objektkredit',
                $credit->expense_kind === 'tied' ? 'gebunden' : 'neu', $credit->decided_on->format('d.m.Y'), $credit->decided_by, $credit->decision_ref,
                $credit->gross_cents / 100, $c['supplements_cents'] / 100, $c['limit_cents'] / 100, $credit->contributions_cents / 100,
                $c['expense_cents'] / 100, $c['income_cents'] / 100, $c['open_cents'] / 100, $c['available_cents'] / 100,
                $credit->settled_on?->format('d.m.Y'), $credit->accepted_on?->format('d.m.Y'), $credit->accepted_by,
            ], 'bold' => false];
        }
        $file->sheet('Verpflichtungskredite', [
            'Nr.', 'Vorhaben', 'Art', 'Ausgabe', 'Beschluss vom', 'Organ', 'Beschluss-Nr.', 'Kredit brutto', 'Zusatzkredite', 'Kreditsumme',
            'Zugesicherte Beiträge', 'Ausgaben', 'Einnahmen', 'Offene Verpflichtungen', 'Verfügbar', 'Abgerechnet am', 'Abgenommen am', 'Abgenommen durch',
        ], $commitments);

        return $file->build();
    }

    /**
     * @param  array<string, mixed>  $row
     * @return list<float|int>
     */
    private static function amounts(array $row): array
    {
        return array_map(fn (string $key) => (int) $row[$key] / 100, ReportService::AMOUNTS);
    }
}
