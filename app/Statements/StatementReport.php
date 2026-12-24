<?php

namespace App\Statements;

use App\Enums\StatementKind;
use App\Finance\Hrm2;
use App\Models\Statement;
use App\Models\StatementCode;
use App\Models\StatementLine;

/**
 * Tabellen eines Abschlusses nach dem Formularsatz des Gemeindeamts, immer aus den gespeicherten Zeilen gerechnet.
 * Dieselben Tabellen gehen an Oberfläche, PDF, Excel und Kontrolle beim Einlesen. «sum» nennt die Zeilen einer Summe mit
 * ihrem Vorzeichen (Formel in Excel), «input» eine Angabe zum Bearbeiten.
 *
 * @phpstan-type Row array{type: string, level: int, code: string|null, name: string, cells: list<int|string|null>, line: string|null, note?: string|null, input?: string, sum?: array<int, int>}
 * @phpstan-type Column array{group: string|null, label: string, format: string}
 * @phpstan-type ChartRow array{label: string, current_cents: int, compare_cents: int}
 * @phpstan-type Table array{key: string, title: string, subtitle: string, columns: list<Column>, rows: list<Row>}
 */
final class StatementReport
{
    /** Ansichten in der Reihenfolge des Formularsatzes: Teil und Untertitel */
    public const VIEWS = [
        'notes_er' => ['Erfolgsrechnung', 'Begründung der Abweichungen, Institutionelle Gliederung'],
        'notes_ir' => ['Investitionsrechnung', 'Begründung der Abweichungen, Institutionelle Gliederung'],
        'taxes' => ['Steuerertrag und Steuerfuss', 'Steuerbedarf und Steuerertrag'],
        'financing' => ['Finanzierung', 'Selbstfinanzierung und Finanzierungssaldo'],
        'balanced_budget' => ['Haushaltsgleichgewicht', 'Ausgleich des Budgets'],
        'er_steps' => ['Erfolgsrechnung', 'Gestufter Erfolgsausweis'],
        'ir_vv_groups' => ['Investitionsrechnung Verwaltungsvermögen', 'Sachgruppen'],
        'ir_fv_groups' => ['Investitionsrechnung Finanzvermögen', 'Sachgruppen'],
        'balance_summary' => ['Bilanz', 'Zusammenfassung'],
        'cash_flow' => ['Geldflussrechnung', 'Geldflussrechnung - indirekte Methode'],
        'equity' => ['Anhang', 'Eigenkapitalnachweis'],
        'er_institution_total' => ['Erfolgsrechnung', 'Hauptaufgabenbereiche (Institutionelle Gliederung)'],
        'er_institution' => ['Erfolgsrechnung', 'Einzelkonten nach Institutionen'],
        'er_dimension' => ['Erfolgsrechnung', 'Institutionen mit Dimensionen'],
        'er_function_total' => ['Erfolgsrechnung', 'Hauptaufgabenbereiche (Funktionale Gliederung)'],
        'er_function' => ['Erfolgsrechnung', 'Einzelkonten nach Funktionen'],
        'ir_vv_institution_total' => ['Investitionsrechnung Verwaltungsvermögen', 'Hauptaufgabenbereiche (Institutionelle Gliederung)'],
        'ir_vv_institution' => ['Investitionsrechnung Verwaltungsvermögen', 'Einzelkonten nach Institutionen'],
        'ir_vv_dimension' => ['Investitionsrechnung Verwaltungsvermögen', 'Institutionen mit Dimensionen'],
        'ir_vv_function_total' => ['Investitionsrechnung Verwaltungsvermögen', 'Hauptaufgabenbereiche (Funktionale Gliederung)'],
        'ir_vv_function' => ['Investitionsrechnung Verwaltungsvermögen', 'Einzelkonten nach Funktionen'],
        'ir_fv_institution_total' => ['Investitionsrechnung Finanzvermögen', 'Hauptaufgabenbereiche (Institutionelle Gliederung)'],
        'ir_fv_institution' => ['Investitionsrechnung Finanzvermögen', 'Einzelkonten nach Institutionen'],
        'ir_fv_function_total' => ['Investitionsrechnung Finanzvermögen', 'Hauptaufgabenbereiche (Funktionale Gliederung)'],
        'ir_fv_function' => ['Investitionsrechnung Finanzvermögen', 'Einzelkonten nach Funktionen'],
        'balance' => ['Bilanz', 'Einzelkonten'],
        'depreciation' => ['Anhang', 'Abschreibungen und Wertberichtigungen des Verwaltungsvermögens'],
        'key_figures' => ['Anhang', 'Finanzkennzahlen'],
    ];

    /** Aufwertungen des Verwaltungsvermögens: 4391 nach Formularsatz, 4490 in älteren Kontenplänen */
    public const REVALUATION = ['4391', '4490'];

    /** Hauptaufgabenbereiche der funktionalen Gliederung */
    private const FUNCTION_AREAS = [
        '0' => 'Allgemeine Verwaltung', '1' => 'Öffentliche Ordnung und Sicherheit', '2' => 'Bildung', '3' => 'Kultur, Sport und Freizeit',
        '4' => 'Gesundheit', '5' => 'Soziale Sicherheit', '6' => 'Verkehr und Nachrichtenübermittlung',
        '7' => 'Umweltschutz und Raumordnung', '8' => 'Volkswirtschaft', '9' => 'Finanzen und Steuern',
    ];

    /** Sachgruppen der Investitionsrechnung Finanzvermögen */
    private const FV_GROUPS = [
        '70' => 'Investitionen in Sach- und immaterielle Anlagen', '72' => 'Erwerbs- und Verkaufsnebenkosten von Sach- und immateriellen Anlagen',
        '75' => 'Übertragung von Sach- und immateriellen Anlagen aus dem Verwaltungsvermögen',
        '77' => 'Übertragung von realisierten Gewinnen aus Sach- und immateriellen Anlagen in die Erfolgsrechnung',
        '80' => 'Verkauf von Sach- und immateriellen Anlagen', '82' => 'Beiträge Dritter für Sach- und immaterielle Anlagen',
        '85' => 'Übertragung von Sach- und immateriellen Anlagen ins Verwaltungsvermögen',
        '87' => 'Übertragung von realisierten Verlusten aus Sach- und immateriellen Anlagen in die Erfolgsrechnung',
    ];

    /** Bilanz: Zwischensummen und ihre Kontengruppen */
    private const BALANCE_GROUPS = [
        'Umlaufvermögen' => ['100' => 'Flüssige Mittel und kurzfristige Geldanlagen', '101' => 'Forderungen', '102' => 'Kurzfristige Finanzanlagen', '104' => 'Aktive Rechnungsabgrenzungen', '106' => 'Vorräte und angefangene Arbeiten'],
        'Anlagevermögen Finanzvermögen' => ['107' => 'Langfristige Finanzanlagen', '108' => 'Sach- und immaterielle Anlagen FV', '109' => 'Forderungen gegenüber Fonds im Fremdkapital'],
        'Anlagevermögen Verwaltungsvermögen' => ['140' => 'Sachanlagen VV', '142' => 'Immaterielle Anlagen', '144' => 'Darlehen', '145' => 'Beteiligungen, Grundkapitalien', '146' => 'Investitionsbeiträge'],
        'Kurzfristiges Fremdkapital' => ['200' => 'Laufende Verbindlichkeiten', '201' => 'Kurzfristige Finanzverbindlichkeiten', '204' => 'Passive Rechnungsabgrenzungen', '205' => 'Kurzfristige Rückstellungen'],
        'Langfristiges Fremdkapital' => ['206' => 'Langfristige Finanzverbindlichkeiten', '208' => 'Langfristige Rückstellungen', '209' => 'Verbindlichkeiten gegenüber Fonds im Fremdkapital'],
        'Zweckgebundenes Eigenkapital' => ['290' => 'Spezialfinanzierungen im Eigenkapital', '291' => 'Fonds im Eigenkapital', '292' => 'Rücklagen der Globalbudgetbereiche', '293' => 'Vorfinanzierungen'],
        'Zweckfreies Eigenkapital' => ['294' => 'Finanzpolitische Reserve', '295' => 'Aufwertungsreserve (Einführung HRM2)', '296' => 'Marktwertreserve auf Finanzinstrumenten', '298' => 'Übriges Eigenkapital', '299' => 'Bilanzüberschuss/-fehlbetrag'],
    ];

    /** @var array<string, list<StatementLine>> Abschnitt → Zeilen */
    private array $lines = [];

    /** @var array<string, array<string, string>> */
    private array $names = [];

    private readonly StatementAnnex $annex;

    public function __construct(public readonly Statement $statement)
    {
        foreach ($statement->lines()->get() as $line) {
            $this->lines[$line->section][] = $line;
        }
        foreach ($statement->codes()->get(['id', 'scheme', 'code', 'name']) as $code) {
            /** @var StatementCode $code */
            $this->names[$code->scheme][$code->code] = $code->name;
        }
        foreach ($this->lines as &$lines) {
            usort($lines, fn (StatementLine $a, StatementLine $b) => [$a->account_code, (string) $a->project_code] <=> [$b->account_code, (string) $b->project_code]);
        }
        unset($lines);
        $this->annex = new StatementAnnex($this, $statement);
    }

    public static function isIncome(string $account): bool
    {
        return in_array($account[0] ?? '', ['4', '6', '8'], true);
    }

    /**
     * Codes von der obersten Stufe bis zum Code selbst. Institutionen haben 1, 2 und 4 Stellen, Funktionen 1 bis 4.
     *
     * @return list<string>
     */
    public static function path(string $scheme, string $code): array
    {
        return array_map(fn (int $n) => substr($code, 0, $n), $scheme === 'institution' ? [1, 2, 4] : [1, 2, 3, 4]);
    }

    /** @return array<string, string> Ansichten mit Inhalt → Bezeichnung */
    public function available(): array
    {
        $out = [];
        foreach (self::VIEWS as $key => [$title, $subtitle]) {
            if ($this->has($key)) {
                $out[$key] = "{$title}: {$subtitle}";
            }
        }

        return $out;
    }

    /** @return Table */
    public function table(string $key): array
    {
        [$title, $subtitle] = self::VIEWS[$key];
        $years = $this->statement->kind->columns($this->statement->year);
        $columns = array_map(fn (string $label) => self::column($label), $years);
        [$columns, $rows] = match (true) {
            in_array($key, StatementAnnex::VIEWS, true) => $this->annex->table($key),
            $key === 'er_steps' => [$columns, $this->steps()],
            $key === 'financing' => [$columns, $this->financing()],
            str_ends_with($key, '_groups') => [$columns, $this->investmentGroups(substr($key, 0, 5))],
            str_starts_with($key, 'notes_') => $this->notes($key === 'notes_er' ? ['er'] : ['ir_vv', 'ir_fv'], $years),
            str_starts_with($key, 'balance') => [$this->balanceColumns($key === 'balance'), $key === 'balance' ? $this->balance() : $this->balanceSummary()],
            default => [$this->sides($years, str_starts_with($key, 'er')), $this->accounts($key)],
        };

        return ['key' => $key, 'title' => $title, 'subtitle' => $subtitle, 'columns' => $columns, 'rows' => $rows];
    }

    /**
     * Aufwand, Ertrag, Ergebnis und Nettoinvestitionen je Spalte.
     *
     * @return array{expense: list<int>, income: list<int>, result: list<int>, net_investment: list<int>}
     */
    public function totals(): array
    {
        $er = $this->sum('er');
        $ir = $this->sum('ir_vv');
        $out = ['expense' => [], 'income' => [], 'result' => [], 'net_investment' => []];
        for ($i = 0; $i < 3; $i++) {
            $out['expense'][] = (int) $er[2 * $i];
            $out['income'][] = (int) $er[2 * $i + 1];
            $out['result'][] = (int) $er[2 * $i + 1] - (int) $er[2 * $i];
            $out['net_investment'][] = (int) $ir[2 * $i] - (int) $ir[2 * $i + 1];
        }

        return $out;
    }

    /**
     * Zahlen der Grafiken: Aufwand und Ertrag nach Sachgruppen, Nettoaufwand nach Aufgaben, Verlauf über die drei Spalten.
     * Interne Verrechnungen (39, 49) heben sich auf und fehlen darum.
     *
     * @return array{expense: list<ChartRow>, income: list<ChartRow>, functions: list<ChartRow>, years: list<array{label: string, expense_cents: int, income_cents: int, net_investment_cents: int}>}
     */
    public function charts(): array
    {
        $groups = function (string $class): array {
            $out = [];
            foreach (Hrm2::GROUPS as $code => $name) {
                $code = (string) $code;
                [$current, $compare] = $code[0] === $class && $code[1] !== '9' ? $this->groupSum('er', [$code]) : [0, 0];
                if ($current !== 0 || $compare !== 0) {
                    $out[] = ['label' => "{$code} {$name}", 'current_cents' => $current, 'compare_cents' => $compare];
                }
            }

            return $out;
        };
        $functions = [];
        foreach ($this->byFunction('er', ['3', '4']) as [$function, $account, $cents]) {
            $sign = $account[0] === '3' ? 1 : -1;
            $functions[$function] ??= ['label' => trim($function.' '.$this->name('function', $function)), 'current_cents' => 0, 'compare_cents' => 0];
            $functions[$function]['current_cents'] += $sign * $cents[0];
            $functions[$function]['compare_cents'] += $sign * $cents[1];
        }
        // Finanzen und Steuern (9) decken den Aufwand der übrigen Aufgaben
        $functions = array_values(array_filter($functions, fn (array $row, string|int $code) => ((string) $code)[0] !== '9' && ($row['current_cents'] !== 0 || $row['compare_cents'] !== 0), ARRAY_FILTER_USE_BOTH));
        usort($functions, fn (array $a, array $b) => $b['current_cents'] <=> $a['current_cents']);
        $totals = $this->totals();
        $years = [];
        foreach ($this->statement->kind->columns($this->statement->year) as $i => $label) {
            $years[] = ['label' => $label, 'expense_cents' => $totals['expense'][$i], 'income_cents' => $totals['income'][$i], 'net_investment_cents' => $totals['net_investment'][$i]];
        }

        return ['expense' => $groups('3'), 'income' => $groups('4'), 'functions' => $functions, 'years' => $years];
    }

    /**
     * Kontrollen über die Teile hinweg. Sie zeigen nach einer Änderung, was noch nicht zusammenpasst.
     *
     * @return list<array{label: string, difference_cents: int}>
     */
    public function checks(): array
    {
        $checks = [];
        foreach (['er_dim' => ['er', 'Erfolgsrechnung'], 'ir_vv_dim' => ['ir_vv', 'Investitionen']] as $section => [$main, $label]) {
            foreach (array_unique(array_map(fn (StatementLine $l) => (string) $l->institution_code, $this->lines[$section] ?? [])) as $institution) {
                $same = fn (StatementLine $l) => $l->institution_code === $institution;
                $a = $this->sum($main, $same);
                $b = $this->sum($section, $same);
                $checks[] = ['label' => "{$label}: Institution {$institution} und ihre Dimensionen", 'difference_cents' => ((int) $a[0] - (int) $a[1]) - ((int) $b[0] - (int) $b[1])];
            }
        }
        if (isset($this->lines['balance'])) {
            $end = fn (string $prefix) => array_sum(array_map(fn (StatementLine $l) => str_starts_with($l->account_code, $prefix) ? (int) $l->current_cents : 0, $this->lines['balance']));
            $checks[] = ['label' => 'Bilanz: Aktiven und Passiven', 'difference_cents' => $end('1') + $end('2')];
            $checks[] = ['label' => 'Bilanz: Jahresergebnis und Ergebnis der Erfolgsrechnung', 'difference_cents' => -$end('2990') - $this->totals()['result'][0]];
        }

        return [...$checks, ...$this->annex->checks()];
    }

    private function has(string $key): bool
    {
        if (in_array($key, StatementAnnex::VIEWS, true)) {
            $kind = in_array($key, StatementAnnex::BUDGET_VIEWS, true) ? StatementKind::Budget : StatementKind::Accounts;
            $common = ! in_array($key, [...StatementAnnex::BUDGET_VIEWS, ...StatementAnnex::ACCOUNTS_VIEWS], true);

            return isset($this->lines['er']) && ($common || $this->statement->kind === $kind) && ($kind === StatementKind::Budget || $common || $this->hasBalance());
        }
        $section = match (true) {
            in_array($key, ['er_steps', 'financing'], true) => 'er',
            $key === 'ir_fv_groups' => 'ir_vv',
            str_starts_with($key, 'balance') => 'balance',
            str_ends_with($key, '_dimension') => str_starts_with($key, 'er') ? 'er_dim' : 'ir_vv_dim',
            default => str_starts_with($key, 'er') ? 'er' : substr($key, 0, 5),
        };
        if (str_starts_with($key, 'notes_')) {
            $sections = $key === 'notes_er' ? ['er'] : ['ir_vv', 'ir_fv'];

            return $this->noted($sections) !== [];
        }
        $lines = $this->lines[$section] ?? [];
        if (str_starts_with($key, 'ir_fv_institution')) {
            $lines = array_filter($lines, fn (StatementLine $l) => $l->institution_code !== null);
        }

        return $lines !== [];
    }

    public function name(string $scheme, string $code): string
    {
        return $this->names[$scheme][$code] ?? $code;
    }

    /** @return Column */
    private static function column(string $label, ?string $group = null, string $format = 'amount'): array
    {
        return ['group' => $group, 'label' => $label, 'format' => $format];
    }

    /**
     * @param  array{string, string, string}  $years
     * @return list<Column>
     */
    private function sides(array $years, bool $er): array
    {
        $columns = [];
        foreach ($years as $year) {
            $columns[] = self::column($er ? 'Aufwand' : 'Ausgaben', $year);
            $columns[] = self::column($er ? 'Ertrag' : 'Einnahmen', $year);
        }

        return $columns;
    }

    /**
     * Sechs Beträge einer Zeile: je Spalte Aufwand und Ertrag.
     *
     * @return list<int|null>
     */
    private static function cells(StatementLine $line): array
    {
        $cells = [];
        foreach ($line->cents() as $cents) {
            array_push($cells, ...(self::isIncome($line->account_code) ? [null, $cents] : [$cents, null]));
        }

        return $cells;
    }

    /**
     * @param  callable(StatementLine): bool|null  $filter
     * @return list<int|null>
     */
    private function sum(string $section, ?callable $filter = null): array
    {
        return self::addUp($filter === null ? $this->lines[$section] ?? [] : array_filter($this->lines[$section] ?? [], $filter));
    }

    /**
     * @param  iterable<StatementLine>  $lines
     * @return list<int|null>
     */
    private static function addUp(iterable $lines): array
    {
        $sum = [null, null, null, null, null, null];
        foreach ($lines as $line) {
            foreach (self::cells($line) as $i => $value) {
                if ($value !== null) {
                    $sum[$i] = (int) $sum[$i] + $value;
                }
            }
        }

        return array_values($sum);
    }

    /**
     * @param  list<int|string|null>  $cells
     * @return Row
     */
    public static function row(string $type, int $level, ?string $code, string $name, array $cells, ?string $line = null): array
    {
        return ['type' => $type, 'level' => $level, 'code' => $code, 'name' => $name, 'cells' => $cells, 'line' => $line];
    }

    /**
     * Summe mit Verweis auf ihre Teile. Der Verweis fehlt, wenn die Teile die Summe nicht ergeben, damit eine Formel in
     * Excel nie einen anderen Betrag zeigt.
     *
     * @param  list<Row>  $rows  bisherige Zeilen der Tabelle
     * @param  list<int|string|null>  $cells
     * @param  array<int, int>  $parts  Zeile → Vorzeichen
     * @return Row
     */
    public static function sumRow(array $rows, string $type, string $name, array $cells, array $parts): array
    {
        $row = self::row($type, 0, null, $name, $cells);
        foreach ($cells as $i => $cell) {
            $sum = 0;
            foreach ($parts as $index => $factor) {
                $sum += $factor * (int) ($rows[$index]['cells'][$i] ?? 0);
            }
            if ($cell !== null && $cell !== $sum) {
                return $row;
            }
        }

        return $row + ['sum' => $parts];
    }

    /**
     * Beträge je Funktion und Konto.
     *
     * @param  list<string>  $prefixes
     * @return list<array{string, string, list<int>}>
     */
    public function byFunction(string $section, array $prefixes): array
    {
        $out = [];
        foreach ($this->lines[$section] ?? [] as $line) {
            if (array_filter($prefixes, fn (string $p) => str_starts_with($line->account_code, $p)) === []) {
                continue;
            }
            $key = $line->function_code.'|'.$line->account_code;
            $out[$key] ??= [(string) $line->function_code, $line->account_code, [0, 0, 0]];
            foreach ($line->cents() as $i => $cents) {
                $out[$key][2][$i] += (int) $cents;
            }
        }
        ksort($out, SORT_STRING);

        return array_values(array_map(fn (array $row) => [$row[0], $row[1], $row[2]], $out));
    }

    /** @return list<int> Selbstfinanzierung je Spalte */
    public function selfFinancing(): array
    {
        foreach ($this->financing() as $row) {
            if ($row['name'] === 'Selbstfinanzierung') {
                return array_map(intval(...), $row['cells']);
            }
        }

        return [0, 0, 0];
    }

    /** @return list<Row> */
    private function accounts(string $key): array
    {
        $er = str_starts_with($key, 'er');
        $section = $er ? 'er' : substr($key, 0, 5);
        if (str_ends_with($key, '_dimension')) {
            return $this->dimensions($section);
        }
        $scheme = str_contains($key, '_function') ? 'function' : 'institution';
        $total = $this->sum($section);
        $rows = str_ends_with($key, '_total') ? $this->areas($section, $scheme) : $this->tree($section, $scheme, $this->closing($section, $total));

        $closing = $this->closingRows($er, $total, ! str_ends_with($key, '_total') && ($er || $scheme === 'institution') && $this->closingCode($scheme) !== null);
        if (str_ends_with($key, '_total') && isset($closing[1])) {
            $closing[0] = self::sumRow($rows, 'total', $closing[0]['name'], $closing[0]['cells'], array_fill_keys(array_keys($rows), 1));
            $closing[2] = self::sumRow([...$rows, $closing[0], $closing[1]], 'total', 'Total', $closing[2]['cells'] ?? [], [count($rows) => 1, count($rows) + 1 => 1]);
        }

        return [...$rows, ...$closing];
    }

    /** @return list<Row> */
    private function areas(string $section, string $scheme): array
    {
        $areas = $scheme === 'function' ? self::FUNCTION_AREAS : array_filter($this->names['institution'] ?? [], fn ($code) => strlen((string) $code) === 1, ARRAY_FILTER_USE_KEY);
        ksort($areas, SORT_STRING);
        $column = "{$scheme}_code";
        $rows = [];
        foreach ($areas as $code => $name) {
            $cells = $this->sum($section, fn (StatementLine $l) => str_starts_with((string) $l->getAttribute($column), (string) $code));
            if ($section !== 'er' && $scheme === 'institution' && array_filter($cells) === []) {
                continue;
            }
            $rows[] = self::row('group', 0, (string) $code, $name, array_map(intval(...), $cells));
        }

        return $rows;
    }

    /**
     * Gliederung mit Zwischensummen, Konten und Vorhaben.
     *
     * @param  list<array{string, string, list<int|null>}>  $closing  Abschlusskonten
     * @return list<Row>
     */
    private function tree(string $section, string $scheme, array $closing): array
    {
        $owners = [];
        foreach ($this->lines[$section] ?? [] as $line) {
            $owners[(string) $line->getAttribute("{$scheme}_code")][] = $line;
        }
        $closingCode = $this->closingCode($scheme);
        if ($closing !== [] && $closingCode !== null) {
            $owners[$closingCode] ??= [];
        } else {
            $closing = [];
        }
        ksort($owners, SORT_STRING);
        $closingSum = self::merge(array_column($closing, 2));
        $rows = [];
        $open = [];
        foreach ($owners as $owner => $lines) {
            $owner = (string) $owner;
            foreach ($owner === '' ? [] : self::path($scheme, $owner) as $level => $code) {
                if (($open[$level] ?? null) === $code) {
                    continue;
                }
                $open = array_slice($open, 0, $level);
                $open[$level] = $code;
                $cells = $this->sum($section, fn (StatementLine $l) => str_starts_with((string) $l->getAttribute("{$scheme}_code"), $code));
                if ($closing !== [] && str_starts_with((string) $closingCode, $code)) {
                    $cells = self::merge([$cells, $closingSum]);
                }
                $rows[] = self::row('group', strlen($code) === 4 ? 3 : $level, $code, $this->name($scheme, $code), $cells);
            }
            if ($owner === '') {
                $rows[] = self::row('group', 0, null, 'Nicht zugeordnet', self::addUp($lines));
            }
            array_push($rows, ...$this->accountRows($lines));
            if ($closing !== [] && $owner === $closingCode) {
                foreach ($closing as [$code, $name, $cells]) {
                    $rows[] = self::row('closing', 4, $code, $name, $cells);
                }
            }
        }

        return $rows;
    }

    /**
     * Ein Konto kommt in einer Funktion oft aus mehreren Institutionen: Dann steht die Summe ohne Verweis auf eine Zeile.
     *
     * @param  list<StatementLine>  $lines  nach Konto und Vorhaben sortiert
     * @return list<Row>
     */
    private function accountRows(array $lines): array
    {
        $accounts = [];
        foreach ($lines as $line) {
            $accounts[$line->account_code][(string) $line->project_code][] = $line;
        }
        $rows = [];
        foreach ($accounts as $account => $projects) {
            $account = (string) $account;
            $direct = $projects[''] ?? [];
            $all = array_merge(...array_values($projects));
            $single = count($projects) === 1 && count($direct) === 1 ? $direct[0]->id : null;
            $rows[] = self::row('line', 4, $account, $this->name('account', $account), self::addUp($all), $single);
            if ($single === null && count($projects) === 1 && $direct !== []) {
                continue;
            }
            foreach ($single === null ? $projects : [] as $project => $items) {
                $rows[] = self::row('project', 5, (string) $project === '' ? null : (string) $project,
                    (string) $project === '' ? 'Ohne Vorhaben' : $this->name('project', (string) $project), self::addUp($items), count($items) === 1 ? $items[0]->id : null);
            }
        }

        return $rows;
    }

    private function closingCode(string $scheme): ?string
    {
        return $scheme === 'institution' ? $this->statement->closing_institution : $this->statement->closing_function;
    }

    /**
     * Abschlusskonten mit berechneten Beträgen: Ergebnis der Erfolgsrechnung bzw. Übertrag der Investitionen.
     *
     * @param  list<int|null>  $total
     * @return list<array{string, string, list<int|null>}>
     */
    private function closing(string $section, array $total): array
    {
        if ($section === 'er') {
            $surplus = $deficit = [null, null, null, null, null, null];
            for ($i = 0; $i < 6; $i += 2) {
                $result = (int) $total[$i + 1] - (int) $total[$i];
                $surplus[$i] = $result > 0 ? $result : null;
                $deficit[$i + 1] = $result < 0 ? -$result : null;
            }

            return self::used([['9000.00', 'Ertragsüberschuss Erfolgsrechnung', array_values($surplus)], ['9001.00', 'Aufwandüberschuss Erfolgsrechnung', array_values($deficit)]]);
        }
        if ($section !== 'ir_vv') {
            return [];
        }
        $received = $spent = [null, null, null, null, null, null];
        for ($i = 0; $i < 6; $i += 2) {
            $received[$i] = $total[$i + 1];
            $spent[$i + 1] = $total[$i];
        }

        return self::used([['5900.00', 'Passivierte Einnahmen', array_values($received)], ['6900.00', 'Aktivierte Ausgaben', array_values($spent)]]);
    }

    /**
     * @param  list<array{string, string, list<int|null>}>  $rows
     * @return list<array{string, string, list<int|null>}> nur Zeilen mit einem Betrag
     */
    private static function used(array $rows): array
    {
        return array_values(array_filter($rows, fn (array $row) => array_filter($row[2]) !== []));
    }

    /**
     * @param  list<int|null>  $total
     * @return list<Row>
     */
    private function closingRows(bool $er, array $total, bool $balanced): array
    {
        $total = array_map(intval(...), $total);
        $net = $both = [0, 0, 0, 0, 0, 0];
        for ($i = 0; $i < 6; $i += 2) {
            $difference = $total[$i + 1] - $total[$i];
            $net[$i] = max(0, $difference);
            $net[$i + 1] = max(0, -$difference);
            $both[$i] = $both[$i + 1] = $er ? max($total[$i], $total[$i + 1]) : $total[$i] + $total[$i + 1];
        }
        if ($balanced) {
            return [self::row('total', 0, null, 'Total', array_values($both))];
        }
        if (! $er) {
            for ($i = 0; $i < 6; $i += 2) {
                $both[$i] = $both[$i + 1] = max($total[$i], $total[$i + 1]);
            }
        }

        return [
            self::row('total', 0, null, $er ? 'Total Aufwand / Ertrag' : 'Total Ausgaben / Einnahmen', $total),
            self::row('subtotal', 0, null, $er ? 'Ertragsüberschuss / Aufwandüberschuss' : 'Einnahmenüberschuss / Nettoinvestitionen', array_values($net)),
            self::row('total', 0, null, 'Total', array_values($both)),
        ];
    }

    /** @return list<Row> */
    private function dimensions(string $section): array
    {
        $institutions = [];
        foreach ($this->lines["{$section}_dim"] ?? [] as $line) {
            $institutions[(string) $line->institution_code][(string) $line->dimension_code][] = $line;
        }
        ksort($institutions, SORT_STRING);
        $rows = [];
        foreach ($institutions as $institution => $dimensions) {
            $institution = (string) $institution;
            foreach (array_keys($this->names['dimension'] ?? []) as $code) {
                [$owner, $dimension] = explode('/', $code.'/');
                if ($owner === $institution && $section === 'er') {
                    $dimensions[$dimension] ??= [];
                }
            }
            ksort($dimensions, SORT_STRING);
            $sum = self::addUp(array_merge(...array_values($dimensions)));
            $rows[] = self::row('group', 0, $institution, $this->name('institution', $institution), $sum);
            $net = [];
            for ($i = 0; $i < 6; $i += 2) {
                $difference = (int) $sum[$i] - (int) $sum[$i + 1];
                array_push($net, $difference < 0 ? -$difference : null, $difference > 0 ? $difference : null);
            }
            $rows[] = self::row('subtotal', 0, null, $section === 'er' ? 'Nettoergebnis' : 'Nettoinvestitionen', $net);
            foreach ($dimensions as $dimension => $lines) {
                $rows[] = self::row('group', 3, (string) $dimension, $this->name('dimension', "{$institution}/{$dimension}"), self::addUp($lines));
                array_push($rows, ...$this->accountRows($lines));
            }
        }

        return $rows;
    }

    /**
     * Summe je Sachgruppe und Spalte, ohne Unterscheidung von Aufwand und Ertrag.
     *
     * @param  list<string>  $prefixes
     * @return list<int>
     */
    public function groupSum(string $section, array $prefixes): array
    {
        $sum = [0, 0, 0];
        foreach ($this->lines[$section] ?? [] as $line) {
            foreach ($prefixes as $prefix) {
                if (str_starts_with($line->account_code, $prefix)) {
                    foreach ($line->cents() as $i => $cents) {
                        $sum[$i] += (int) $cents;
                    }
                }
            }
        }

        return $sum;
    }

    /**
     * @param  list<list<int|null>>  $lists
     * @return list<int|null>
     */
    private static function merge(array $lists): array
    {
        $sum = [null, null, null, null, null, null];
        foreach ($lists as $list) {
            foreach ($list as $i => $value) {
                if ($value !== null) {
                    $sum[$i] = (int) $sum[$i] + $value;
                }
            }
        }

        return array_values($sum);
    }

    /**
     * @param  list<int>  $a
     * @param  list<int>  $b
     * @return list<int>
     */
    private static function minus(array $a, array $b): array
    {
        return array_map(fn (int $x, int $y) => $x - $y, $a, $b);
    }

    /** @return list<Row> */
    private function steps(): array
    {
        $rows = [];
        /** @var array<string, int> $at Sachgruppe oder Summe → Zeile */
        $at = [];
        $group = function (string $code) use (&$rows, &$at): void {
            $suffix = $code === '39' ? ': Aufwand' : ($code === '49' ? ': Ertrag' : '');
            $at[$code] = count($rows);
            $rows[] = self::row('line', 0, $code, Hrm2::GROUPS[$code].$suffix, $this->groupSum('er', [$code]));
        };
        $total = function (string $key, string $name, array $cells, array $plus, array $minus = [], string $type = 'total') use (&$rows, &$at): void {
            $parts = array_fill_keys(array_map(fn (string $k) => $at[$k], $plus), 1) + array_fill_keys(array_map(fn (string $k) => $at[$k], $minus), -1);
            $row = self::sumRow($rows, $type, $name, array_values($cells), $parts);
            $at[$key] = count($rows);
            $rows[] = $row;
        };
        $expense = ['30', '31', '33', '35', '36', '37'];
        $income = ['40', '41', '42', '43', '45', '46', '47'];
        array_map($group, $expense);
        $total('cost', 'Total betrieblicher Aufwand', $this->groupSum('er', $expense), $expense);
        array_map($group, $income);
        $total('revenue', 'Total betrieblicher Ertrag', $this->groupSum('er', $income), $income);
        $total('operating', 'Ergebnis aus betrieblicher Tätigkeit', $operating = self::minus($this->groupSum('er', $income), $this->groupSum('er', $expense)), ['revenue'], ['cost'], 'subtotal');
        array_map($group, ['34', '44']);
        $total('financial', 'Ergebnis aus Finanzierung', $financial = self::minus($this->groupSum('er', ['44']), $this->groupSum('er', ['34'])), ['44'], ['34'], 'subtotal');
        $total('ordinary', 'Operatives Ergebnis', array_map(fn (int $a, int $b) => $a + $b, $operating, $financial), ['operating', 'financial']);
        array_map($group, ['38', '48']);
        $total('extraordinary', 'Ausserordentliches Ergebnis', self::minus($this->groupSum('er', ['48']), $this->groupSum('er', ['38'])), ['48'], ['38'], 'subtotal');
        $total('result', 'Gesamtergebnis Erfolgsrechnung: Ertragsüberschuss (+), Aufwandüberschuss (-)', $this->totals()['result'], ['ordinary', 'extraordinary']);
        array_map($group, ['39', '49']);
        $total('all_cost', 'Total Aufwand', $this->totals()['expense'], ['cost', '34', '38', '39']);
        $total('all_revenue', 'Total Ertrag', $this->totals()['income'], ['revenue', '44', '48', '49']);

        return $rows;
    }

    /** @return list<Row> */
    private function financing(): array
    {
        $totals = $this->totals();
        $parts = [
            ['+', 'Ertragsüberschuss', array_map(fn (int $v) => max(0, $v), $totals['result'])],
            ['-', 'Aufwandüberschuss', array_map(fn (int $v) => max(0, -$v), $totals['result'])],
            ['+', 'Aufwand für Abschreibungen und Wertberichtigungen', $this->groupSum('er', ['33', '364', '365', '366'])],
            ['-', 'Ertrag aus Aufwertungen', $this->groupSum('er', self::REVALUATION)],
            ['+', 'Einlagen in Fonds und Spezialfinanzierungen', $this->groupSum('er', ['35'])],
            ['-', 'Entnahmen aus Fonds und Spezialfinanzierungen', $this->groupSum('er', ['45'])],
            ['+', 'Einlagen in das Eigenkapital', $this->groupSum('er', ['389'])],
            ['-', 'Entnahmen aus dem Eigenkapital', $this->groupSum('er', ['489'])],
        ];
        $rows = [];
        $own = [0, 0, 0];
        foreach ($parts as [$sign, $name, $cells]) {
            $rows[] = self::row('line', 0, $sign, $name, $cells);
            $own = array_map(fn (int $sum, int $value) => $sign === '+' ? $sum + $value : $sum - $value, $own, $cells);
        }
        $net = $totals['net_investment'];
        $signs = array_map(fn (array $part) => $part[0] === '+' ? 1 : -1, $parts);
        $rows[] = self::sumRow($rows, 'total', 'Selbstfinanzierung', $own, $signs);
        $rows[] = self::row('line', 0, './.', 'Nettoinvestitionen Verwaltungsvermögen', $net);
        $rows[] = self::sumRow($rows, 'total', 'Finanzierungsüberschuss (+), Finanzierungsfehlbetrag (-)', self::minus($own, $net), [count($rows) - 2 => 1, count($rows) - 1 => -1]);
        $rows[] = self::row('subtotal', 0, null, 'Selbstfinanzierungsgrad',
            array_map(fn (int $o, int $n) => $n > 0 ? number_format($o / $n * 100, 2, '.', '').' %' : null, $own, $net));

        return $rows;
    }

    /** @return list<Row> */
    private function investmentGroups(string $section): array
    {
        $names = $section === 'ir_vv' ? array_filter(Hrm2::GROUPS, fn ($c) => in_array(((string) $c)[0], ['5', '6'], true) && ((string) $c)[1] !== '9', ARRAY_FILTER_USE_KEY) : self::FV_GROUPS;
        [$out, $in] = $section === 'ir_vv' ? ['5', '6'] : ['7', '8'];
        $rows = [];
        $totals = [];
        foreach ([$out => 'Total Investitionsausgaben', $in => 'Total Investitionseinnahmen'] as $class => $label) {
            $parts = [];
            foreach ($names as $code => $name) {
                if (str_starts_with((string) $code, (string) $class)) {
                    $parts[count($rows)] = 1;
                    $rows[] = self::row('line', 0, (string) $code, $name, $this->groupSum($section, [(string) $code]));
                }
            }
            $totals[count($rows)] = (string) $class === $in ? 1 : -1;
            $rows[] = self::sumRow($rows, 'total', $label, $this->groupSum($section, [(string) $class]), $parts);
        }
        $rows[] = self::sumRow($rows, 'total', 'Nettoinvestitionen (-), Einnahmenüberschuss (+)', self::minus($this->groupSum($section, [$in]), $this->groupSum($section, [$out])), $totals);

        return $rows;
    }

    /** @return list<Column> */
    private function balanceColumns(bool $change): array
    {
        $year = $this->statement->year;
        $columns = [self::column("01.01.{$year}"), self::column("31.12.{$year}")];

        return $change ? [...$columns, self::column('Veränderung')] : $columns;
    }

    /**
     * @param  list<string>  $prefixes
     * @return array{int, int, int} Anfang, Ende, Veränderung
     */
    private function balanceSum(array $prefixes): array
    {
        [$end, $start] = $this->groupSum('balance', $prefixes);

        return [$start, $end, $end - $start];
    }

    /** @return list<Row> */
    private function balance(): array
    {
        $rows = [];
        $open = [];
        foreach ($this->lines['balance'] ?? [] as $line) {
            foreach ([1, 2, 3, 4] as $level => $length) {
                $code = substr($line->account_code, 0, $length);
                if (($open[$level] ?? null) === $code) {
                    continue;
                }
                $open = array_slice($open, 0, $level);
                $open[$level] = $code;
                $rows[] = self::row('group', $level, $code, $this->name('balance', $code), $this->balanceSum([$code]));
            }
            $start = $line->compare_cents;
            $end = $line->current_cents;
            $rows[] = self::row('line', 4, $line->account_code, $this->name('balance', $line->account_code), [$start, $end, (int) $end - (int) $start], $line->id);
        }

        return $rows;
    }

    /** @return list<Row> */
    private function balanceSummary(): array
    {
        $rows = [];
        /** @var array<string, int> $at Summe → Zeile */
        $at = [];
        $total = function (string $name, array $prefixes, array $parts, string $type = 'total') use (&$rows, &$at): void {
            $row = self::sumRow($rows, $type, $name, array_slice($this->balanceSum(array_values($prefixes)), 0, 2), $parts);
            $at[$name] = count($rows);
            $rows[] = $row;
        };
        foreach (self::BALANCE_GROUPS as $name => $groups) {
            $parts = [];
            foreach ($groups as $code => $label) {
                $parts[count($rows)] = 1;
                $rows[] = self::row('line', 0, (string) $code, $label, array_slice($this->balanceSum([(string) $code]), 0, 2));
            }
            $total($name, array_map(strval(...), array_keys($groups)), $parts, 'subtotal');
            foreach (match ($name) {
                'Anlagevermögen Finanzvermögen' => ['Total Finanzvermögen' => ['10', 'Umlaufvermögen', $name]],
                'Anlagevermögen Verwaltungsvermögen' => ['Total Verwaltungsvermögen' => ['14', $name], 'Total Aktiven' => ['1', 'Total Finanzvermögen', 'Total Verwaltungsvermögen']],
                'Langfristiges Fremdkapital' => ['Total Fremdkapital' => ['20', 'Kurzfristiges Fremdkapital', $name]],
                'Zweckfreies Eigenkapital' => ['Total Eigenkapital' => ['29', 'Zweckgebundenes Eigenkapital', $name], 'Total Passiven' => ['2', 'Total Fremdkapital', 'Total Eigenkapital']],
                default => [],
            } as $label => $of) {
                $total($label, [$of[0]], array_fill_keys(array_map(fn (string $part) => $at[$part], array_slice($of, 1)), 1));
            }
        }

        return $rows;
    }

    /**
     * @param  list<string>  $sections
     * @return list<StatementLine> Zeilen mit Begründung, nach Institution, Konto und Vorhaben
     */
    private function noted(array $sections): array
    {
        $lines = array_values(array_filter(array_merge(...array_map(fn (string $s) => $this->lines[$s] ?? [], $sections)), fn (StatementLine $l) => $l->note !== null));
        usort($lines, fn (StatementLine $a, StatementLine $b) => [(string) $a->institution_code, $a->account_code, (string) $a->project_code] <=> [(string) $b->institution_code, $b->account_code, (string) $b->project_code]);

        return $lines;
    }

    /**
     * Begründungen: Abweichung gegenüber der Vergleichsspalte, Ertrag mit negativem Vorzeichen.
     *
     * @param  list<string>  $sections
     * @param  array{string, string, string}  $years
     * @return array{list<Column>, list<Row>}
     */
    private function notes(array $sections, array $years): array
    {
        $rows = [];
        $owner = $account = null;
        foreach ($this->noted($sections) as $line) {
            if ($line->institution_code !== $owner) {
                $owner = $line->institution_code;
                $account = null;
                $rows[] = self::row('group', 3, $owner, $owner === null ? 'Nicht zugeordnet' : $this->name('institution', $owner), [null, null, null, null]);
            }
            if ($line->project_code !== null && $account !== $line->account_code) {
                // Kontozeile über den Vorhaben: Summe aller Vorhaben des Kontos
                $same = fn (StatementLine $l) => $l->institution_code === $owner && $l->account_code === $line->account_code;
                $sum = $this->sum($line->section, $same);
                $side = self::isIncome($line->account_code) ? 1 : 0;
                $rows[] = self::row('line', 4, $line->account_code, $this->name('account', $line->account_code), self::deviation($line->account_code, $sum[$side], $sum[2 + $side]));
            }
            $account = $line->account_code;
            $cells = self::deviation($account, $line->current_cents, $line->compare_cents);
            $rows[] = ($line->project_code === null
                ? self::row('line', 4, $account, $this->name('account', $account), $cells, $line->id)
                : self::row('project', 5, $line->project_code, $this->name('project', $line->project_code), $cells, $line->id)) + ['note' => $line->note];
        }

        return [[self::column($years[0]), self::column($years[1]), self::column('Abw. Betrag'), self::column('in %', null, 'text')], $rows];
    }

    /** @return list<int|string|null> Betrag, Vergleich, Abweichung in Rappen und Prozent (100 ohne Vergleich); Ertrag negativ */
    private static function deviation(string $account, ?int $current, ?int $compare): array
    {
        $sign = self::isIncome($account) ? -1 : 1;
        $current = $sign * (int) $current;
        $compare = $sign * (int) $compare;

        return [$current, $compare, $current - $compare, $current === $compare ? null : number_format($compare === 0 ? 100 : ($current - $compare) / $compare * 100, 2, '.', '').' %'];
    }

    /** Hat der Abschluss eine Bilanz? Budgets haben keine. */
    public function hasBalance(): bool
    {
        return $this->statement->kind === StatementKind::Accounts && isset($this->lines['balance']);
    }
}
