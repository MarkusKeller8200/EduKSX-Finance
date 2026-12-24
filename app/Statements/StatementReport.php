<?php

namespace App\Statements;

use App\Enums\StatementKind;
use App\Finance\Hrm2;
use App\Models\Statement;
use App\Models\StatementCode;
use App\Models\StatementLine;

/**
 * Tabellen eines Abschlusses nach dem Formularsatz des Gemeindeamts, immer aus den gespeicherten Zeilen gerechnet.
 * Dieselben Tabellen gehen an Oberfläche, PDF und Kontrolle beim Einlesen.
 *
 * @phpstan-type Row array{type: string, level: int, code: string|null, name: string, cells: list<int|string|null>, line: string|null, note?: string|null}
 * @phpstan-type Column array{group: string|null, label: string, format: string}
 * @phpstan-type Table array{key: string, title: string, subtitle: string, columns: list<Column>, rows: list<Row>}
 */
final class StatementReport
{
    /** Ansichten in der Reihenfolge des Formularsatzes: Teil und Untertitel */
    public const VIEWS = [
        'notes_er' => ['Erfolgsrechnung', 'Begründung der Abweichungen, Institutionelle Gliederung'],
        'notes_ir' => ['Investitionsrechnung', 'Begründung der Abweichungen, Institutionelle Gliederung'],
        'financing' => ['Finanzierung', 'Selbstfinanzierung und Finanzierungssaldo'],
        'er_steps' => ['Erfolgsrechnung', 'Gestufter Erfolgsausweis'],
        'ir_vv_groups' => ['Investitionsrechnung Verwaltungsvermögen', 'Sachgruppen'],
        'ir_fv_groups' => ['Investitionsrechnung Finanzvermögen', 'Sachgruppen'],
        'balance_summary' => ['Bilanz', 'Zusammenfassung'],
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
    ];

    /** Hauptaufgabenbereiche der funktionalen Gliederung */
    private const FUNCTION_AREAS = [
        '0' => 'Allgemeine Verwaltung', '1' => 'Öffentliche Ordnung und Sicherheit', '2' => 'Bildung', '3' => 'Kultur, Sport und Freizeit',
        '4' => 'Gesundheit', '5' => 'Soziale Sicherheit', '6' => 'Verkehr und Nachrichtenübermittlung',
        '7' => 'Umweltschutz und Raumordnung', '8' => 'Volkswirtschaft', '9' => 'Finanzen und Steuern',
    ];

    /** Sachgruppen der Investitionsrechnung Finanzvermögen */
    private const FV_GROUPS = [
        '70' => 'Investitionen in Sachanlagen', '72' => 'Erwerbs- und Verkaufsnebenkosten von Sachanlagen',
        '75' => 'Übertragung von Sachanlagen aus dem Verwaltungsvermögen',
        '77' => 'Übertragung von realisierten Gewinnen aus Sachanlagen in die Erfolgsrechnung',
        '80' => 'Verkauf von Sachanlagen', '82' => 'Beiträge Dritter für Sachanlagen',
        '85' => 'Übertragung von Sachanlagen ins Verwaltungsvermögen',
        '87' => 'Übertragung von realisierten Verlusten aus Sachanlagen in die Erfolgsrechnung',
    ];

    /** Bilanz: Zwischensummen und ihre Kontengruppen */
    private const BALANCE_GROUPS = [
        'Umlaufvermögen' => ['100' => 'Flüssige Mittel und kurzfristige Geldanlagen', '101' => 'Forderungen', '102' => 'Kurzfristige Finanzanlagen', '104' => 'Aktive Rechnungsabgrenzungen (RA)', '106' => 'Vorräte und angefangene Arbeiten'],
        'Anlagevermögen Finanzvermögen' => ['107' => 'Langfristige Finanzanlagen', '108' => 'Sachanlagen Finanzvermögen', '109' => 'Forderungen gegenüber Fonds im Fremdkapital'],
        'Anlagevermögen Verwaltungsvermögen' => ['140' => 'Sachanlagen Verwaltungsvermögen', '142' => 'Immaterielle Anlagen', '144' => 'Darlehen', '145' => 'Beteiligungen, Grundkapitalien', '146' => 'Investitionsbeiträge'],
        'Kurzfristiges Fremdkapital' => ['200' => 'Laufende Verbindlichkeiten', '201' => 'Kurzfristige Finanzverbindlichkeiten', '204' => 'Passive Rechnungsabgrenzungen (RA)', '205' => 'Kurzfristige Rückstellungen'],
        'Langfristiges Fremdkapital' => ['206' => 'Langfristige Finanzverbindlichkeiten', '208' => 'Langfristige Rückstellungen', '209' => 'Verbindlichkeiten gegenüber Fonds im Fremdkapital'],
        'Zweckgebundenes Eigenkapital' => ['290' => 'Spezialfinanzierungen im Eigenkapital', '291' => 'Fonds im Eigenkapital', '292' => 'Rücklagen der Globalbudgetbereiche', '293' => 'Vorfinanzierungen'],
        'Zweckfreies Eigenkapital' => ['294' => 'Finanzpolitische Reserve', '295' => 'Aufwertungsreserve (Einführung HRM2)', '296' => 'Neubewertungsreserve Finanzvermögen', '298' => 'Übriges Eigenkapital', '299' => 'Bilanzüberschuss/-fehlbetrag'],
    ];

    /** @var array<string, list<StatementLine>> Abschnitt → Zeilen */
    private array $lines = [];

    /** @var array<string, array<string, string>> */
    private array $names = [];

    public function __construct(private readonly Statement $statement)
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

        return $checks;
    }

    private function has(string $key): bool
    {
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

    private function name(string $scheme, string $code): string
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
    private static function row(string $type, int $level, ?string $code, string $name, array $cells, ?string $line = null): array
    {
        return ['type' => $type, 'level' => $level, 'code' => $code, 'name' => $name, 'cells' => $cells, 'line' => $line];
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

        return [...$rows, ...$this->closingRows($er, $total, ! str_ends_with($key, '_total') && ($er || $scheme === 'institution') && $this->closingCode($scheme) !== null)];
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
    private function groupSum(string $section, array $prefixes): array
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
        $group = function (string $code) use (&$rows): void {
            $suffix = $code === '39' ? ': Aufwand' : ($code === '49' ? ': Ertrag' : '');
            $rows[] = self::row('line', 0, $code, Hrm2::GROUPS[$code].$suffix, $this->groupSum('er', [$code]));
        };
        $total = function (string $name, array $cells, string $type = 'total') use (&$rows): void {
            $rows[] = self::row($type, 0, null, $name, array_values($cells));
        };
        $expense = ['30', '31', '33', '35', '36', '37'];
        $income = ['40', '41', '42', '43', '45', '46', '47'];
        array_map($group, $expense);
        $total('Total betrieblicher Aufwand', $this->groupSum('er', $expense));
        array_map($group, $income);
        $total('Total betrieblicher Ertrag', $this->groupSum('er', $income));
        $total('Ergebnis aus betrieblicher Tätigkeit', $operating = self::minus($this->groupSum('er', $income), $this->groupSum('er', $expense)), 'subtotal');
        array_map($group, ['34', '44']);
        $total('Ergebnis aus Finanzierung', $financial = self::minus($this->groupSum('er', ['44']), $this->groupSum('er', ['34'])), 'subtotal');
        $total('Operatives Ergebnis', array_map(fn (int $a, int $b) => $a + $b, $operating, $financial));
        array_map($group, ['38', '48']);
        $total('Ausserordentliches Ergebnis', self::minus($this->groupSum('er', ['48']), $this->groupSum('er', ['38'])), 'subtotal');
        $total('Gesamtergebnis Erfolgsrechnung: Ertragsüberschuss (+), Aufwandüberschuss (-)', $this->totals()['result']);
        array_map($group, ['39', '49']);
        $total('Total Aufwand', $this->totals()['expense']);
        $total('Total Ertrag', $this->totals()['income']);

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
            ['-', 'Ertrag aus Aufwertungen', $this->groupSum('er', ['4490'])],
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
        $rows[] = self::row('total', 0, null, 'Selbstfinanzierung', $own);
        $rows[] = self::row('line', 0, './.', 'Nettoinvestitionen Verwaltungsvermögen', $net);
        $rows[] = self::row('total', 0, null, 'Finanzierungsüberschuss (+), Finanzierungsfehlbetrag (-)', self::minus($own, $net));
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
        foreach ([$out => 'Total Investitionsausgaben', $in => 'Total Investitionseinnahmen'] as $class => $label) {
            foreach ($names as $code => $name) {
                if (str_starts_with((string) $code, (string) $class)) {
                    $rows[] = self::row('line', 0, (string) $code, $name, $this->groupSum($section, [(string) $code]));
                }
            }
            $rows[] = self::row('total', 0, null, $label, $this->groupSum($section, [(string) $class]));
        }
        $rows[] = self::row('total', 0, null, 'Nettoinvestitionen (-), Einnahmenüberschuss (+)', self::minus($this->groupSum($section, [$in]), $this->groupSum($section, [$out])));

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
        $total = fn (string $name, string $prefix): array => self::row('total', 0, null, $name, array_slice($this->balanceSum([$prefix]), 0, 2));
        foreach (self::BALANCE_GROUPS as $name => $groups) {
            foreach ($groups as $code => $label) {
                $rows[] = self::row('line', 0, (string) $code, $label, array_slice($this->balanceSum([(string) $code]), 0, 2));
            }
            $rows[] = self::row('subtotal', 0, null, $name, array_slice($this->balanceSum(array_map(strval(...), array_keys($groups))), 0, 2));
            array_push($rows, ...match ($name) {
                'Anlagevermögen Finanzvermögen' => [$total('Total Finanzvermögen', '10')],
                'Anlagevermögen Verwaltungsvermögen' => [$total('Total Verwaltungsvermögen', '14'), $total('Total Aktiven', '1')],
                'Langfristiges Fremdkapital' => [$total('Total Fremdkapital', '20')],
                'Zweckfreies Eigenkapital' => [$total('Total Eigenkapital', '29'), $total('Total Passiven', '2')],
                default => [],
            });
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
