<?php

namespace App\Finance;

use App\Models\Ledger;
use App\Models\LedgerAccount;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * Auswertung nach HRM2 für ein Rechnungsjahr: Budgetkredit, Nachtragskredite, Ist, offene Verpflichtungen, Abweichung und
 * Vorjahr; gegliedert nach Sachgruppen, Funktionen oder Kostenstellen. Aufwand und Ertrag sowie Investitionsausgaben
 * und -einnahmen bleiben getrennt (Bruttodarstellung).
 */
final class ReportService
{
    /** Gliederung → Bezeichnung */
    public const DIMENSIONS = [
        'sachgruppe' => 'Sachgruppen',
        'funktion' => 'Funktionen',
        'kostenstelle' => 'Kostenstellen',
    ];

    public const AMOUNTS = ['budget_cents', 'supplement_cents', 'credit_cents', 'actual_cents', 'open_cents', 'available_cents', 'previous_cents'];

    /**
     * @return array{dimension: string, has_previous: bool, sections: list<array<string, mixed>>, totals: list<array<string, mixed>>}
     */
    public function report(Ledger $ledger, string $dimension = 'sachgruppe'): array
    {
        if (! array_key_exists($dimension, self::DIMENSIONS)) {
            throw new InvalidArgumentException('Unbekannte Gliederung.');
        }
        $previous = Ledger::query()->where('year', $ledger->year - 1)->first();
        $rows = $this->rows($ledger, $previous);

        /** @var array<string, array<string, mixed>> $sections */
        $sections = [];
        foreach ($rows as $row) {
            // Aufwand und Ertrag nie im gleichen Abschnitt verrechnen
            [$sectionKey, $sectionLabel, $groupKey, $groupLabel] = match ($dimension) {
                'sachgruppe' => [$row['class'], $row['class'].' '.$row['class_name'], $row['group'], $row['group'].' '.$row['group_name']],
                'funktion' => [$row['class'], $row['class'].' '.$row['class_name'], $row['function_code'] ?? '–', $row['function_code'] === null ? 'Ohne Funktion' : $row['function_code'].' '.$row['function_name']],
                'kostenstelle' => [$row['class'], $row['class'].' '.$row['class_name'], $row['cost_center'], $row['cost_center'].' '.$row['cost_center_name']],
            };
            $sections[$sectionKey] ??= ['key' => $sectionKey, 'label' => $sectionLabel, 'groups' => []] + self::zero();
            $sections[$sectionKey]['groups'][$groupKey] ??= ['key' => $groupKey, 'label' => $groupLabel, 'rows' => []] + self::zero();
            $sections[$sectionKey]['groups'][$groupKey]['rows'][] = $row;
            foreach (self::AMOUNTS as $key) {
                $sections[$sectionKey][$key] += $row[$key];
                $sections[$sectionKey]['groups'][$groupKey][$key] += $row[$key];
            }
        }
        ksort($sections, SORT_STRING);
        foreach ($sections as &$section) {
            ksort($section['groups'], SORT_STRING);
            $section['groups'] = array_values($section['groups']);
        }
        unset($section);

        return [
            'dimension' => $dimension,
            'has_previous' => $previous !== null,
            'sections' => array_values($sections),
            'totals' => self::totals($sections),
        ];
    }

    /**
     * Eine Zeile je Konto (Kostenstelle × Sachkonto).
     *
     * @return list<array{id: string|null, number: string, name: string, class: string, class_name: string, group: string, group_name: string, function_code: string|null, function_name: string|null, cost_center: string, cost_center_name: string, budget_cents: int, supplement_cents: int, credit_cents: int, actual_cents: int, open_cents: int, available_cents: int, previous_cents: int}>
     */
    public function rows(Ledger $ledger, ?Ledger $previous = null): array
    {
        $before = [];
        if ($previous !== null) {
            foreach ($this->accounts($previous) as $account) {
                $before[$account->cost_center_id.'|'.$account->account_id] = $account;
            }
        }
        $rows = [];
        foreach ($this->accounts($ledger) as $account) {
            $key = $account->cost_center_id.'|'.$account->account_id;
            $rows[] = self::row($account, true, isset($before[$key]) ? (int) $before[$key]->getAttribute('effective_cents') : 0);
            unset($before[$key]);
        }
        // Konten, die es nur im Vorjahr gab: für einen ehrlichen Vergleich mitführen
        foreach ($before as $account) {
            $actual = (int) $account->getAttribute('effective_cents');
            if ($actual !== 0) {
                $rows[] = self::row($account, false, $actual);
            }
        }
        usort($rows, fn (array $a, array $b) => strcmp($a['number'], $b['number']));

        return $rows;
    }

    /** @return iterable<LedgerAccount> */
    private function accounts(Ledger $ledger): iterable
    {
        return LedgerAccount::query()->where('ledger_id', $ledger->id)->with(['costCenter', 'account'])
            ->withSum('invoiceRecords as effective_cents', 'amount_cents')
            ->withSum(['invoiceRecords as open_cents' => fn (Builder $q) => $q->whereNull('amount_cents')], 'planned_cents')
            ->withSum('supplementaryCredits as supplement_cents', 'amount_cents')
            ->get();
    }

    /**
     * @return array{id: string|null, number: string, name: string, class: string, class_name: string, group: string, group_name: string, function_code: string|null, function_name: string|null, cost_center: string, cost_center_name: string, budget_cents: int, supplement_cents: int, credit_cents: int, actual_cents: int, open_cents: int, available_cents: int, previous_cents: int}
     */
    private static function row(LedgerAccount $account, bool $current, int $previous): array
    {
        $code = $account->account->code;
        $budget = $current ? (int) $account->budget_cents : 0;
        $supplement = $current ? (int) $account->getAttribute('supplement_cents') : 0;
        $actual = $current ? (int) $account->getAttribute('effective_cents') : 0;
        $open = $current ? (int) $account->getAttribute('open_cents') : 0;

        return [
            'id' => $current ? $account->id : null,
            'number' => $account->number(),
            'name' => $account->overview_label ?? $account->account->name,
            'class' => Hrm2::classCode($code),
            'class_name' => Hrm2::className($code),
            'group' => Hrm2::groupCode($code),
            'group_name' => Hrm2::groupName($code),
            'function_code' => $account->costCenter->function_code,
            'function_name' => Hrm2::functionName($account->costCenter->function_code),
            'cost_center' => $account->costCenter->code,
            'cost_center_name' => $account->costCenter->name,
            'budget_cents' => $budget,
            'supplement_cents' => $supplement,
            'credit_cents' => $budget + $supplement,
            'actual_cents' => $actual,
            'open_cents' => $open,
            'available_cents' => $budget + $supplement - $actual - $open,
            'previous_cents' => $previous,
        ];
    }

    /**
     * Saldo der Erfolgsrechnung (Aufwand − Ertrag) und der Investitionsrechnung (Ausgaben − Einnahmen).
     *
     * @param  array<int|string, array<string, mixed>>  $sections
     * @return list<array<string, mixed>>
     */
    private static function totals(array $sections): array
    {
        $out = [];
        foreach ([['3', '4', 'Nettoaufwand Erfolgsrechnung'], ['5', '6', 'Nettoinvestitionen']] as [$expense, $income, $label]) {
            if (! isset($sections[$expense]) && ! isset($sections[$income])) {
                continue;
            }
            $total = ['label' => $label];
            foreach (self::AMOUNTS as $key) {
                $total[$key] = (int) ($sections[$expense][$key] ?? 0) - (int) ($sections[$income][$key] ?? 0);
            }
            $out[] = $total;
        }

        return $out;
    }

    /** @return array<string, int> */
    private static function zero(): array
    {
        return array_fill_keys(self::AMOUNTS, 0);
    }
}
