<?php

namespace App\Statements;

use App\Enums\StatementKind;
use App\Models\Statement;
use App\Models\StatementInput;

/**
 * Tabellen des Formularsatzes, die auf Erfolgsrechnung, Investitionsrechnung und Bilanz aufbauen: Steuerertrag,
 * Haushaltsgleichgewicht, Abschreibungen, Finanzkennzahlen, Geldflussrechnung und Eigenkapitalnachweis.
 * Was sich nicht rechnen lässt, steht in den Angaben (StatementInput).
 *
 * @phpstan-import-type Row from StatementReport
 * @phpstan-import-type Column from StatementReport
 */
final class StatementAnnex
{
    public const BUDGET_VIEWS = ['taxes', 'depreciation'];

    public const ACCOUNTS_VIEWS = ['cash_flow', 'equity'];

    public const VIEWS = [...self::BUDGET_VIEWS, ...self::ACCOUNTS_VIEWS, 'balanced_budget', 'key_figures'];

    /** Ordentliche Steuern des Rechnungsjahres; frühere Jahre stehen auf den übrigen Unterkonten */
    private const TAXES = [
        '4000.0' => 'Einkommenssteuer natürliche Personen Rechnungsjahr', '4001.0' => 'Vermögenssteuer natürliche Personen Rechnungsjahr',
        '4010.0' => 'Gewinnsteuer juristische Personen Rechnungsjahr', '4011.0' => 'Kapitalsteuer juristische Personen Rechnungsjahr',
    ];

    /**
     * Geldflussrechnung in der Reihenfolge des Formulars: Schlüssel, Zeichen, Bezeichnung, Muster zum Einlesen. Zeilen mit
     * «=» sind Summen aller Zeilen seit der letzten Summe, die Teile der übrigen Summen stehen in CASH_SUMS.
     */
    private const CASH_FLOW = [
        ['result', '', 'Jahresergebnis Erfolgsrechnung: Ertragsüberschuss (+), Aufwandüberschuss (-)', '/^Jahresergebnis/'],
        ['depreciation', '+', 'Abschreibungen Verwaltungsvermögen', '/^Abschreibungen/'],
        ['receivables', '+/-', 'Abnahme / Zunahme Forderungen', '/Forderungen/'],
        ['accrued_assets', '+/-', 'Abnahme / Zunahme Aktive Rechnungsabgrenzungen', '/Aktive Rechnungsabgr/'],
        ['inventory', '+/-', 'Abnahme / Zunahme Vorräte und angefangene Arbeiten', '/Vorräte/'],
        ['loans', '+/-', 'Wertberichtigungen / Wertaufholungen Darlehen u. Beteiligungen VV', '/Darlehen/'],
        ['securities_value', '+/-', 'Wertberichtigungen / Wertaufholungen auf Finanzanlagen (nicht realisiert)', '/Finanzanlagen \(nicht/'],
        ['securities_gain', '+/-', 'Verluste / Gewinne auf Finanzanlagen (realisiert)', '/Finanzanlagen \(real/'],
        ['property_value', '+/-', 'Wertberichtigungen / Wertaufholungen Sach- und immaterielle Anlagen FV (nicht realisiert)', '/nlagen FV \(nicht/'],
        ['property_gain', '+/-', 'Verluste / Gewinne auf Sach- und immaterielle Anlagen FV (realisiert)', '/nlagen FV \(real/'],
        ['side_costs', '-', 'Nicht liquiditätswirksame Erwerbs- und Verkaufsnebenkosten FV', '/^Nicht liquid/'],
        ['payables', '+/-', 'Zunahme / Abnahme Laufende Verbindlichkeiten', '/Laufende Verb/'],
        ['accrued_liabilities', '+/-', 'Zunahme / Abnahme Passive Rechnungsabgrenzungen', '/Passive Rechnungsabgr/'],
        ['provisions', '+/-', 'Bildung / Auflösung Rückstellungen der Erfolgsrechnung', '/Rückstellungen der Erf/'],
        ['funds', '+/-', 'Einlagen / Entnahmen Fonds/Spezialfinanzierungen FK u. EK', '/Spezialfinanz/'],
        ['equity', '+/-', 'Einlagen / Entnahmen Eigenkapital', '/Eigenkapital/'],
        ['own_work', '-', 'Übertragungen in die Investitionsrechnung (Aktivierte Eigenleistungen)', '/Eigenleistungen/'],
        ['operating', '=', 'Geldfluss aus betrieblicher Tätigkeit (Cashflow)', '/^Geldfluss aus betr/'],
        ['spending', '-', 'Investitionsausgaben Verwaltungsvermögen', '/^Investitionsausgaben/'],
        ['receipts', '+', 'Investitionseinnahmen Verwaltungsvermögen', '/^Investitionseinnahmen/'],
        ['net_investment', '=', 'Saldo der Investitionsrechnung (Nettoinvestitionen)', '/^Saldo der Inv/'],
        ['to_fv', '-', 'Übertragungen Verwaltungs- ins Finanzvermögen', '/^Übertragungen Verw/'],
        ['to_vv', '+', 'Übertragungen Finanz- ins Verwaltungsvermögen', '/^Übertragungen Fin/'],
        ['accrued_assets_ir', '+/-', 'Abnahme / Zunahme Aktive Rechnungsabgrenzungen IR', '/Aktive Rechnungsabgr/'],
        ['accrued_liabilities_ir', '+/-', 'Zunahme / Abnahme Passive Rechnungsabgrenzungen IR', '/Passive Rechnungsabgr/'],
        ['provisions_ir', '+/-', 'Bildung / Auflösung Rückstellungen der Investitionsrechnung', '/Rückstellungen der Inv/'],
        ['fund_withdrawals', '-', 'Entnahmen aus Fonds', '/^Entnahmen aus Fonds/'],
        ['own_work_ir', '+', 'Übertragungen in die Investitionsrechnung (Aktivierte Eigenleistungen)', '/Eigenleistungen/'],
        ['investing_vv', '=', 'Geldfluss aus Investitionstätigkeit ins Verwaltungsvermögen', '/^Geldfluss aus Investitionst/'],
        ['securities', '+/-', 'Abnahme / Zunahme Finanzanlagen FV und derivative Finanzinstrumente', '/Zunahme Finanzanlagen/'],
        ['securities_value_fv', '+/-', 'Wertaufholungen / Wertberichtigungen auf Finanzanlagen (nicht realisiert)', '/Finanzanlagen \(nicht/'],
        ['securities_gain_fv', '+/-', 'Gewinne / Verluste auf Finanzanlagen (realisiert)', '/Finanzanlagen \(real/'],
        ['property', '+/-', 'Abnahme / Zunahme Sach- und immaterielle Anlagen FV', '/Zunahme Sach/'],
        ['property_value_fv', '+/-', 'Wertaufholungen / Wertberichtigungen Sach- und immaterielle Anlagen FV (nicht realisiert)', '/nlagen FV \(nicht/'],
        ['property_gain_fv', '+/-', 'Gewinne / Verluste auf Sach- und immaterielle Anlagen FV (realisiert)', '/nlagen FV \(real/'],
        ['side_costs_fv', '+', 'Nicht liquiditätswirksame Erwerbs- und Verkaufsnebenkosten FV', '/^Nicht liquid/'],
        ['to_fv_fv', '+', 'Übertragungen Verwaltungs- ins Finanzvermögen', '/^Übertragungen Verw/'],
        ['to_vv_fv', '-', 'Übertragungen Finanz- ins Verwaltungsvermögen', '/^Übertragungen Fin/'],
        ['investing_fv', '=', 'Geldfluss aus Anlagentätigkeit ins Finanzvermögen', '/^Geldfluss aus Anlagen/'],
        ['investing', '=', 'Geldfluss aus Investitions- und Anlagentätigkeit', '/^Geldfluss aus Investitions- /'],
        ['short_debt', '+/-', 'Zunahme / Abnahme Kurzfristige Finanzverbindlichkeiten', '/Kurzfristige Finanzv/'],
        ['long_debt', '+/-', 'Zunahme / Abnahme Langfristige Finanzverbindlichkeiten', '/Langfristige Finanzv/'],
        ['account_assets', '+/-', 'Abnahme / Zunahme Kontokorrente mit Dritten (Kontokorrentguthaben)', '/Kontokorrentguthaben/'],
        ['account_debts', '+/-', 'Zunahme / Abnahme Kontokorrente mit Dritten (Kontokorrentschulden)', '/Kontokorrentschulden/'],
        ['financing', '=', 'Geldfluss aus Finanzierungstätigkeit', '/^Geldfluss aus Finanz/'],
        ['change', '=', 'Veränderung Flüssige Mittel und kurzfristige Geldanlagen', '/^Veränderung Flüss/'],
        ['opening', '', 'Stand Flüssige Mittel per 1.1.', '/^Stand Flüssige Mittel per 1\.1/'],
        ['closing', '', 'Stand Flüssige Mittel per 31.12.', '/^Stand Flüssige Mittel per 31/'],
        ['difference', '=', 'Zunahme (+) / Abnahme (-) Flüssige Mittel und kurzfristige Geldanlagen', '/^Zunahme \(\+\)/'],
    ];

    /** Summen, die nicht alle Zeilen seit der letzten Summe addieren: Schlüssel → Vorzeichen */
    private const CASH_SUMS = [
        'investing_vv' => ['net_investment' => 1, 'to_fv' => 1, 'to_vv' => 1, 'accrued_assets_ir' => 1, 'accrued_liabilities_ir' => 1, 'provisions_ir' => 1, 'fund_withdrawals' => 1, 'own_work_ir' => 1],
        'investing' => ['investing_vv' => 1, 'investing_fv' => 1],
        'change' => ['operating' => 1, 'investing' => 1, 'financing' => 1],
        'difference' => ['closing' => 1, 'opening' => -1],
    ];

    /** Eigenkapital: Konto → Bezeichnung, Konten der Einlagen und der Entnahmen */
    private const EQUITY = [
        '2900' => ['Spezialfinanzierungen im Eigenkapital', ['3510'], ['4510']],
        '2910' => ['Fonds im Eigenkapital', ['3511'], ['4511']],
        '2920' => ['Rücklagen der Globalbudgetbereiche', ['3892'], ['4892']],
        '2930' => ['Vorfinanzierungen', ['3893'], ['4893']],
        '2940' => ['Finanzpolitische Reserve', ['3894'], ['4894']],
        '2961' => ['Marktwertreserve auf Finanzinstrumenten', ['3896'], ['4896']],
        '2990' => ['Jahresergebnis', [], []],
        '2999' => ['Kumulierte Ergebnisse der Vorjahre', [], []],
    ];

    /** @var array<string, array{int|null, int|null, int|null}> */
    private array $inputs;

    public function __construct(private readonly StatementReport $report, private readonly Statement $statement)
    {
        $this->inputs = $statement->inputs()->get()->mapWithKeys(fn (StatementInput $i) => [$i->key => $i->values()])->all();
    }

    /**
     * Angaben, die sich erfassen lassen: Schlüssel → Bezeichnung und Spalten (0 Jahr, 1 Vergleich, 2 Vorjahr).
     *
     * @return array<string, array{name: string, columns: list<int>}>
     */
    public static function inputs(StatementKind $kind): array
    {
        $out = [
            'population' => ['name' => 'Anzahl Einwohnerinnen und Einwohner', 'columns' => [0, 1, 2]],
            'tax_rate' => ['name' => 'Steuerfuss in Prozent', 'columns' => [0, 1, 2]],
            'tax_power' => ['name' => 'Steuerkraft pro Einwohnerin und Einwohner in Franken', 'columns' => [0, 1, 2]],
        ];
        if ($kind === StatementKind::Budget) {
            return $out + [
                'financial_assets' => ['name' => 'Finanzvermögen', 'columns' => [2]],
                'debt' => ['name' => 'Fremdkapital', 'columns' => [2]],
            ];
        }
        foreach (self::cashRows() as [$key, $sign, $name]) {
            if ($sign !== '=') {
                $out["cash_{$key}"] = ['name' => $name, 'columns' => [2]];
            }
        }

        return $out;
    }

    /** @return list<array{string, string, string, string}> */
    private static function cashRows(): array
    {
        return self::CASH_FLOW;
    }

    /** @return array<string, int>|null */
    private static function cashParts(string $key): ?array
    {
        return self::CASH_SUMS[$key] ?? null;
    }

    /** @return list<array{string, string}> Schlüssel und Muster der Geldflussrechnung in der Reihenfolge des Formulars */
    public static function cashPatterns(): array
    {
        return array_map(fn (array $row) => [$row[0], $row[3]], self::cashRows());
    }

    /** @return array{list<Column>, list<Row>} */
    public function table(string $key): array
    {
        $years = $this->statement->kind->columns($this->statement->year);

        return match ($key) {
            'taxes' => [[self::column($years[0]), self::column($years[1])], $this->taxes()],
            'depreciation' => [array_map(self::column(...), $years), $this->depreciation()],
            'balanced_budget' => [[self::column($years[0])], $this->balancedBudget()],
            'cash_flow' => [[self::column($years[0]), self::column($years[2])], $this->cashFlow()],
            'equity' => [array_map(self::column(...), ["01.01.{$this->statement->year}", 'Umbuchung', 'Einlagen', 'Entnahmen', 'Jahresergebnis', "31.12.{$this->statement->year}"]), $this->equity()],
            default => [array_map(self::column(...), $years), $this->keyFigures()],
        };
    }

    /**
     * Was nach einer Änderung noch nicht zusammenpasst.
     *
     * @return list<array{label: string, difference_cents: int}>
     */
    public function checks(): array
    {
        if (! $this->report->hasBalance()) {
            return [];
        }
        $cash = $this->cashValues();
        $checks = [['label' => 'Geldflussrechnung und Veränderung der flüssigen Mittel', 'difference_cents' => (int) $cash['change'][0] - (int) $cash['difference'][0]]];
        foreach ($this->equityRows() as [, $name, $cells]) {
            $checks[] = ['label' => "Eigenkapitalnachweis: {$name}", 'difference_cents' => $cells[0] + $cells[1] + $cells[2] - $cells[3] + $cells[4] - $cells[5]];
        }

        return $checks;
    }

    /** @return array<string, array{int|null, int|null}> gerechnete Werte: Jahr und Vorjahr */
    public function cashValues(): array
    {
        $current = $this->cashCurrent();
        $values = [];
        $open = [];
        foreach (self::cashRows() as [$key, $sign]) {
            if ($sign !== '=') {
                $values[$key] = [$current[$key] ?? 0, $this->inputs["cash_{$key}"][2] ?? null];
                $open[$key] = 1;

                continue;
            }
            $sum = [0, 0];
            $known = false;
            foreach (self::cashParts($key) ?? $open as $part => $factor) {
                $known = $known || $values[$part][1] !== null;
                $sum = [$sum[0] + $factor * (int) $values[$part][0], $sum[1] + $factor * (int) $values[$part][1]];
            }
            $values[$key] = [$sum[0], $known ? $sum[1] : null];
            $open = [];
        }

        return $values;
    }

    /** @return array<string, int> */
    private function cashCurrent(): array
    {
        $er = fn (string ...$prefixes): int => $this->report->groupSum('er', array_values($prefixes))[0];
        $ir = fn (string ...$prefixes): int => $this->report->groupSum('ir_vv', array_values($prefixes))[0];
        $fv = fn (string ...$prefixes): int => $this->report->groupSum('ir_fv', array_values($prefixes))[0];
        // Abnahme der Aktiven und Zunahme der (negativ geführten) Passiven sind beide Anfang minus Ende
        $balance = function (string ...$prefixes): int {
            [$end, $start] = $this->report->groupSum('balance', array_values($prefixes));

            return $start - $end;
        };
        $securitiesValue = $er('3440') - $er('4440');
        $securitiesGain = $er('3410') - $er('4410');
        $propertyValue = $er('344') - $er('444') - $securitiesValue;
        $propertyGain = $er('341') - $er('441') - $securitiesGain;
        [$end, $start] = $this->report->groupSum('balance', ['100']);

        return [
            'result' => $this->report->totals()['result'][0], 'depreciation' => $er('33', '366'),
            'receivables' => $balance('101') - $balance('1011'), 'accrued_assets' => $balance('104') - $balance('1046'),
            'inventory' => $balance('106'), 'loans' => $er('364', '365') - $er('4390', '4391', '4490'),
            'securities_value' => $securitiesValue, 'securities_gain' => $securitiesGain, 'property_value' => $propertyValue, 'property_gain' => $propertyGain,
            'payables' => $balance('200') - $balance('2001'), 'accrued_liabilities' => $balance('204') - $balance('2046'),
            'provisions' => $balance('205', '208') - $balance('2058', '2088'), 'funds' => $er('35') - $er('45'),
            'equity' => $er('389') - $er('489'), 'own_work' => -$er('431'),
            'spending' => -$ir('5'), 'receipts' => $ir('6'), 'to_fv' => -$ir('60', '62', '65'), 'to_vv' => $fv('85'),
            'accrued_assets_ir' => $balance('1046'), 'accrued_liabilities_ir' => $balance('2046'), 'provisions_ir' => $balance('2058', '2088'),
            'own_work_ir' => $er('431'),
            'securities' => $balance('102', '107'), 'securities_value_fv' => -$securitiesValue, 'securities_gain_fv' => -$securitiesGain,
            'property' => $balance('108'), 'property_value_fv' => -$propertyValue, 'property_gain_fv' => -$propertyGain,
            'to_fv_fv' => $ir('60', '62', '65'), 'to_vv_fv' => -$fv('85'),
            'short_debt' => $balance('201'), 'long_debt' => $balance('206'), 'account_assets' => $balance('1011'), 'account_debts' => $balance('2001'),
            'opening' => $start, 'closing' => $end,
        ];
    }

    /** @return list<Row> */
    private function cashFlow(): array
    {
        $values = $this->cashValues();
        $rows = [];
        $index = [];
        $open = [];
        foreach (self::cashRows() as [$key, $sign, $name]) {
            $index[$key] = count($rows);
            if ($sign === '=') {
                $sum = [];
                foreach (self::cashParts($key) ?? $open as $part => $factor) {
                    $sum[$index[$part]] = $factor;
                }
                $rows[] = StatementReport::sumRow($rows, 'total', $name, $values[$key], $sum);
                $open = [];
            } else {
                $rows[] = StatementReport::row('line', 0, $sign, $name, $values[$key]) + ['input' => "cash_{$key}"];
                $open[$key] = 1;
            }
        }

        return $rows;
    }

    /** @return list<Row> */
    private function taxes(): array
    {
        $totals = $this->report->totals();
        $two = fn (array $values): array => [(int) $values[0], (int) $values[1]];
        $tax = $two($this->report->groupSum('er', array_keys(self::TAXES)));
        $expense = $two($totals['expense']);
        $other = [$totals['income'][0] - $tax[0], $totals['income'][1] - $tax[1]];
        $need = [$other[0] - $expense[0], $other[1] - $expense[1]];
        $rate = $this->inputs['tax_rate'] ?? [null, null, null];
        // auf tausend Franken gerundet wie im Formular
        $base = array_map(fn (int $t, ?int $r) => $r > 0 ? (int) round($t / $r * 10000 / 100000) * 100000 : null, $tax, [$rate[0], $rate[1]]);
        $rows = [
            StatementReport::row('line', 0, null, 'Gesamtaufwand', $expense),
            StatementReport::row('line', 0, null, 'Ertrag ohne ordentliche Steuern Rechnungsjahr', $other),
        ];
        $rows[] = StatementReport::sumRow($rows, 'total', 'Zu deckender Aufwandüberschuss (-)', $need, [0 => -1, 1 => 1]);
        $rows[] = StatementReport::row('line', 0, null, 'Einfacher Gemeindesteuerertrag netto, 100 %, gerundet', $base);
        $rows[] = StatementReport::row('line', 0, null, 'Steuerfuss', [self::percent($rate[0], 0), self::percent($rate[1], 0)]) + ['input' => 'tax_rate'];
        $parts = [];
        foreach (self::TAXES as $code => $name) {
            $parts[count($rows)] = 1;
            $rows[] = StatementReport::row('line', 0, $code, $name, $two($this->report->groupSum('er', [$code])));
        }
        $rows[] = StatementReport::sumRow($rows, 'total', 'Steuerertrag Rechnungsjahr', $tax, $parts);
        $rows[] = StatementReport::sumRow($rows, 'total', 'Jahresergebnis Erfolgsrechnung: Ertragsüberschuss (+), Aufwandüberschuss (-)', $two($totals['result']), [2 => 1, count($rows) - 1 => 1]);

        return $rows;
    }

    /** @return list<Row> */
    private function depreciation(): array
    {
        $rows = [];
        $parts = [];
        foreach ($this->report->byFunction('er', ['33', '364', '365', '366']) as [$function, $account, $cells]) {
            $parts[count($rows)] = 1;
            $rows[] = StatementReport::row('line', 0, $function, $this->report->name('function', $function).", Konto {$account}", $cells);
        }
        $all = $this->report->groupSum('er', ['33', '364', '365', '366']);
        $rows[] = StatementReport::sumRow($rows, 'total', 'Total', $all, $parts);
        $parts = [];
        foreach (['33' => 'Abschreibungen Verwaltungsvermögen', '364' => 'Wertberichtigungen Darlehen', '365' => 'Wertberichtigungen Beteiligungen', '366' => 'Abschreibungen Investitionsbeiträge'] as $code => $name) {
            $parts[count($rows)] = 1;
            $rows[] = StatementReport::row('line', 0, str_pad((string) $code, 4, 'x'), $name, $this->report->groupSum('er', [(string) $code]));
        }
        $gains = $this->report->groupSum('er', StatementReport::REVALUATION);
        $parts[count($rows)] = -1;
        $rows[] = StatementReport::row('line', 0, '4391', 'Aufwertungen Verwaltungsvermögen', $gains);
        $rows[] = StatementReport::sumRow($rows, 'total', 'Aufwand für Abschreibungen und Wertberichtigungen', array_map(fn (int $a, int $b) => $a - $b, $all, $gains), $parts);

        return $rows;
    }

    /** @return list<Row> */
    private function balancedBudget(): array
    {
        $result = $this->report->totals()['result'];
        if ($this->statement->kind === StatementKind::Accounts) {
            return [
                StatementReport::row('line', 0, null, 'Jahresergebnis gemäss Budget: Ertragsüberschuss (+), Aufwandüberschuss (-)', [$result[1]]),
                StatementReport::row('line', 0, null, 'Jahresergebnis gemäss Jahresrechnung: Ertragsüberschuss (+), Aufwandüberschuss (-)', [$result[0]]),
                StatementReport::row('line', 0, null, 'Die Regelung zum zulässigen Aufwandüberschuss (§ 92 GG) ist für die Jahresrechnung nicht relevant.', [null]),
            ];
        }
        $year = $this->statement->year - 2;
        [$assets, $debt] = [$this->inputs['financial_assets'][2] ?? null, $this->inputs['debt'][2] ?? null];
        $net = $assets === null || $debt === null ? null : $assets - $debt;
        $depreciation = $this->report->groupSum('er', ['33'])[0];
        $share = (int) round($this->report->groupSum('er', array_keys(self::TAXES))[0] * 0.03);
        $rows = [
            StatementReport::row('line', 0, null, 'Jahresergebnis gemäss Budget: Ertragsüberschuss (+), Aufwandüberschuss (-)', [$result[0]]),
            StatementReport::row('line', 0, null, "Finanzvermögen per 31.12.{$year}", [$assets]) + ['input' => 'financial_assets'],
            StatementReport::row('line', 0, null, "Fremdkapital per 31.12.{$year}", [$debt]) + ['input' => 'debt'],
        ];
        $rows[] = StatementReport::sumRow($rows, 'total', "Nettovermögen (+) / Nettoschuld (-) per 31.12.{$year}", [$net], [1 => 1, 2 => -1]);
        $rows[] = StatementReport::row('line', 0, null, 'Zulässiger Aufwandüberschuss bei einem Nettovermögen (§ 92 Abs. 3 GG)', [$net === null ? null : max(0, $net)]);
        $rows[] = StatementReport::row('line', 0, null, 'Abschreibungen allgemeiner Haushalt', [$depreciation]);
        $rows[] = StatementReport::row('line', 0, null, '3 % vom Steuerertrag Rechnungsjahr', [$share]);
        $rows[] = StatementReport::sumRow($rows, 'total', 'Zulässiger Aufwandüberschuss bei einer Nettoschuld (§ 92 Abs. 2 GG)', [$depreciation + $share], [5 => 1, 6 => 1]);
        $rows[] = StatementReport::row('line', 0, '3893', 'Einlagen in Vorfinanzierungen', [$this->report->groupSum('er', ['3893'])[0]]);
        $rows[] = StatementReport::row('line', 0, '3894', 'Einlagen in finanzpolitische Reserve', [$this->report->groupSum('er', ['3894'])[0]]);
        $rows[] = StatementReport::row('line', 0, null, 'Mit Einlagen in Vorfinanzierungen oder Reserve darf im Budget kein Aufwandüberschuss entstehen.', [null]);

        return $rows;
    }

    /** @return array<string, list<float|null>> Kennzahlen je Spalte; Anteile als Bruch, Nettoschuld in Rappen je Person */
    public function ratios(): array
    {
        $own = $this->report->selfFinancing();
        $investment = $this->report->totals()['net_investment'];
        $interest = $this->report->groupSum('er', ['340']);
        $interestIncome = $this->report->groupSum('er', ['440']);
        $income = $this->report->groupSum('er', ['40', '41', '42', '43', '44', '45', '46']);
        $taxes = $this->report->groupSum('er', ['40']);
        $population = $this->inputs['population'] ?? [null, null, null];
        $debt = $this->netDebt();
        $out = ['self_financing' => [], 'interest' => [], 'debt_quotient' => [], 'debt_per_person' => []];
        for ($i = 0; $i < 3; $i++) {
            $out['self_financing'][] = $investment[$i] > 0 ? $own[$i] / $investment[$i] : null;
            $out['interest'][] = $income[$i] > 0 ? ($interest[$i] - $interestIncome[$i]) / $income[$i] : null;
            $out['debt_quotient'][] = $debt[$i] !== null && $taxes[$i] > 0 ? $debt[$i] / $taxes[$i] : null;
            $out['debt_per_person'][] = $debt[$i] !== null && $population[$i] > 0 ? $debt[$i] / ($population[$i] / 100) : null;
        }

        return $out;
    }

    /** @return array{int|null, int|null, int|null} Fremdkapital abzüglich Finanzvermögen */
    private function netDebt(): array
    {
        if ($this->report->hasBalance()) {
            $both = $this->report->groupSum('balance', ['10', '20']);   // Fremdkapital ist negativ

            return [-$both[0], null, -$both[1]];
        }
        [$assets, $debt] = [$this->inputs['financial_assets'][2] ?? null, $this->inputs['debt'][2] ?? null];

        return [null, null, $assets === null || $debt === null ? null : $debt - $assets];
    }

    /** @return list<Row> */
    private function keyFigures(): array
    {
        $ratios = $this->ratios();
        $input = fn (string $key): array => $this->inputs[$key] ?? [null, null, null];
        $number = fn (?float $v): ?string => $v === null ? null : number_format(round($v / 100), 0, '.', "'");
        $share = fn (?float $v): ?string => $v === null ? null : number_format($v * 100, 2, '.', '').' %';

        return [
            StatementReport::row('line', 0, null, 'Anzahl Einwohnerinnen und Einwohner', array_map($number, $input('population'))) + ['input' => 'population'],
            StatementReport::row('line', 0, null, 'Steuerfuss', array_map(fn (?int $v) => self::percent($v, 0), $input('tax_rate'))) + ['input' => 'tax_rate'],
            StatementReport::row('line', 0, null, 'Steuerkraft pro Einwohnerin und Einwohner in Franken (eigene Berechnung)', array_map($number, $input('tax_power'))) + ['input' => 'tax_power'],
            StatementReport::row('line', 0, null, 'Selbstfinanzierungsgrad (über 100 % ideal, 80 bis 100 % gut bis vertretbar, 50 bis 80 % problematisch, darunter ungenügend)', array_map($share, $ratios['self_financing'])),
            StatementReport::row('line', 0, null, 'Zinsbelastungsanteil (bis 4 % gut, 4 bis 9 % genügend, darüber schlecht)', array_map($share, $ratios['interest'])),
            StatementReport::row('line', 0, null, 'Nettoverschuldungsquotient (unter 100 % gut, 100 bis 150 % genügend, darüber schlecht)', array_map($share, $ratios['debt_quotient'])),
            StatementReport::row('line', 0, null, "Nettoschuld I pro Einwohnerin und Einwohner in Franken (negativ Nettovermögen, bis 1'000 gering, bis 2'500 mittel, bis 5'000 hoch, darüber sehr hoch)", array_map($number, $ratios['debt_per_person'])),
        ];
    }

    /** @return list<array{string, string, array{int, int, int, int, int, int}}> Konto, Bezeichnung und Beträge */
    private function equityRows(): array
    {
        $rows = [];
        $previous = -$this->report->groupSum('balance', ['2990'])[1];
        foreach (self::EQUITY as $code => [$name, $deposits, $withdrawals]) {
            $code = (string) $code;
            // Marktwertreserve steht im Kontenplan auf 2961, ältere Bezeichnungen auf 296
            [$end, $start] = $this->report->groupSum('balance', [$code === '2961' ? '296' : $code]);
            $in = $deposits === [] ? 0 : $this->report->groupSum('er', $deposits)[0];
            $out = $withdrawals === [] ? 0 : $this->report->groupSum('er', $withdrawals)[0];
            $transfer = $code === '2990' ? -$previous : ($code === '2999' ? $previous : 0);
            $result = $code === '2990' ? $this->report->totals()['result'][0] : 0;
            $cells = [-$start, $transfer, $in, $out, $result, -$end];
            if (array_filter($cells) !== []) {
                $rows[] = [$code, $name, $cells];
            }
        }

        return $rows;
    }

    /** @return list<Row> */
    private function equity(): array
    {
        $rows = [];
        $parts = [];
        $total = [0, 0, 0, 0, 0, 0];
        foreach ($this->equityRows() as [$code, $name, $cells]) {
            $parts[count($rows)] = 1;
            $rows[] = StatementReport::row('line', 0, $code, $name, $cells);
            $total = array_map(fn (int $a, int $b) => $a + $b, $total, $cells);
        }
        $rows[] = StatementReport::sumRow($rows, 'total', 'Total', $total, $parts);

        return $rows;
    }

    /** @return Column */
    private static function column(string $label): array
    {
        return ['group' => null, 'label' => $label, 'format' => 'amount'];
    }

    private static function percent(?int $hundredths, int $decimals): ?string
    {
        if ($hundredths === null) {
            return null;
        }

        return number_format($hundredths / 100, $hundredths % 100 === 0 ? $decimals : 2, '.', '').' %';
    }
}
