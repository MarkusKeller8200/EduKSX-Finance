<?php

namespace App\Statements;

use App\Finance\Excel\Finding;

/**
 * Setzt die gelesenen Tabellen zu Zeilen zusammen: Jede Zeile kennt Institution, Funktion, Konto und Vorhaben. Das
 * Formular druckt dieselben Zahlen je einmal nach Institution und nach Funktion; der Zusammenhang ist abgeleitet.
 *
 * @phpstan-import-type Values from StatementPdfReader
 *
 * @phpstan-type Line array{section: string, institution_code: string|null, function_code: string|null, dimension_code: string|null, account_code: string, project_code: string|null, cents: array{int|null, int|null, int|null}, note: string|null}
 * @phpstan-type Row array{owner: string, account: string, project: string|null, values: Values}
 */
final class StatementAssembler
{
    /** Übertrag des Ergebnisses: wird immer berechnet und nie gespeichert */
    private const CLOSING = '/^(9\d{3}|59\d\d|69\d\d|79\d\d|89\d\d)\./';

    private const MAX_COMBINATIONS = 100_000;

    /** @var list<Line> */
    public array $lines = [];

    /** @var list<Finding> */
    public array $findings = [];

    public ?string $closingInstitution = null;

    public ?string $closingFunction = null;

    /** @var array<string, string> Institution → Funktion */
    private array $functions = [];

    public function __construct(private readonly StatementPdfReader $reader)
    {
        $this->functions = $this->matchFunctions();
        foreach ($this->rows('er_institution') as $row) {
            $this->add('er', $row, $row['owner'], $this->functions[$row['owner']] ?? null);
        }
        foreach (['er_dimension' => 'er_dim', 'ir_vv_dimension' => 'ir_vv_dim'] as $view => $section) {
            foreach ($this->rows($view) as $row) {
                [$institution, $dimension] = explode('/', $row['owner'].'/');
                $this->add($section, $row, $institution, null, $dimension);
            }
        }
        $this->investments('ir_vv');
        $this->investments('ir_fv');
        foreach ($this->rows('balance') as $row) {
            $this->add('balance', $row, null, null);
        }
        $this->attachNotes();
    }

    /** @return array<string, Row> Zeilen einer Ansicht ohne Abschlusskonten */
    private function rows(string $view): array
    {
        $rows = [];
        foreach ($this->reader->rows[$view] ?? [] as $key => $row) {
            if ($view !== 'balance' && preg_match(self::CLOSING, $row['account'].'.') === 1) {
                if (str_ends_with($view, '_institution')) {
                    $this->closingInstitution = $row['owner'];
                } elseif (str_ends_with($view, '_function')) {
                    $this->closingFunction = $row['owner'];
                }

                continue;
            }
            $rows[$key] = $row;
        }

        return $rows;
    }

    /** @param  Row  $row */
    private function add(string $section, array $row, ?string $institution, ?string $function, ?string $dimension = null): void
    {
        $this->lines[] = [
            'section' => $section, 'institution_code' => $institution, 'function_code' => $function, 'dimension_code' => $dimension,
            'account_code' => $row['account'], 'project_code' => $row['project'],
            'cents' => $section === 'balance' ? [$row['values'][0], $row['values'][1], null] : self::side($row['account'], $row['values']), 'note' => null,
        ];
    }

    /**
     * Drei Beträge auf der Seite des Kontos. Steht ein Betrag auf der anderen Seite, zählt er negativ.
     *
     * @param  Values  $values
     * @return array{int|null, int|null, int|null}
     */
    private static function side(string $account, array $values): array
    {
        $offset = StatementReport::isIncome($account) ? 1 : 0;
        $out = [];
        for ($i = 0; $i < 3; $i++) {
            $own = $values[2 * $i + $offset] ?? null;
            $other = $values[2 * $i + 1 - $offset] ?? null;
            $out[] = $own === null && $other === null ? null : (int) $own - (int) $other;
        }

        return [$out[0], $out[1], $out[2]];
    }

    /**
     * Funktion je Institution. Eine Institution gehört zu genau einer Funktion: Alle ihre Konten kommen dort vor, und
     * kein Betrag einer Funktion wird überschritten bzw. bleibt übrig.
     *
     * @return array<string, string>
     */
    private function matchFunctions(): array
    {
        $institutions = [];
        $functions = [];
        foreach ($this->rows('er_institution') as $row) {
            $institutions[$row['owner']][$row['account']] = self::side($row['account'], $row['values']);
        }
        foreach ($this->rows('er_function') as $row) {
            $functions[$row['owner']][$row['account']] = self::side($row['account'], $row['values']);
        }
        $candidates = [];
        foreach ($institutions as $institution => $accounts) {
            $candidates[$institution] = array_keys(array_filter($functions, fn (array $f) => array_diff_key($accounts, $f) === []));
        }
        $found = [];
        // eindeutige Zuordnungen übernehmen und die Beträge abziehen, bis nichts mehr offen ist
        while ($candidates !== []) {
            uasort($candidates, fn (array $a, array $b) => count($a) <=> count($b));
            $institution = (string) array_key_first($candidates);
            $options = $candidates[$institution];
            unset($candidates[$institution]);
            if (count($options) > 1) {
                $options = $this->plausible($institutions[$institution], $options, $functions);
            }
            if ($options === []) {
                $this->findings[] = Finding::warning('Funktionen', null, "Zur Institution {$institution} passt keine Funktion. Ihre Zahlen fehlen in der Gliederung nach Funktionen.");

                continue;
            }
            $function = (string) $options[0];
            $found[$institution] = $function;
            foreach ($institutions[$institution] as $account => $cents) {
                foreach ($cents as $i => $value) {
                    $functions[$function][$account][$i] = (int) ($functions[$function][$account][$i] ?? 0) - (int) $value;
                }
            }
            // Konto ist verteilt: Weitere Institutionen mit diesem Konto gehören nicht mehr hierher
            foreach ($candidates as $other => $list) {
                $candidates[$other] = array_values(array_filter($list, fn ($f) => (string) $f !== $function || $this->fits($institutions[$other], $functions[$function])));
            }
        }

        return $found;
    }

    /**
     * @param  array<string, array{int|null, int|null, int|null}>  $accounts
     * @param  list<int|string>  $options
     * @param  array<string, array<string, array<int, int|null>>>  $functions
     * @return list<int|string>
     */
    private function plausible(array $accounts, array $options, array $functions): array
    {
        $fitting = array_values(array_filter($options, fn ($f) => $this->fits($accounts, $functions[$f] ?? [])));

        return $fitting === [] ? $options : $fitting;
    }

    /**
     * Ist für jedes Konto noch genug Betrag offen?
     *
     * @param  array<string, array{int|null, int|null, int|null}>  $accounts
     * @param  array<string, array<int, int|null>>  $function
     */
    private function fits(array $accounts, array $function): bool
    {
        foreach ($accounts as $account => $cents) {
            foreach ($cents as $i => $value) {
                $open = $function[$account][$i] ?? 0;
                if ($value !== null && $value !== 0 && ($open === 0 || (($value > 0) === ($open > 0) && abs($value) > abs($open)))) {
                    return false;
                }
            }
        }

        return true;
    }

    /** Investitionen: Vorhaben stehen je nach Formular nur in der Liste nach Funktionen. */
    private function investments(string $part): void
    {
        $institutions = $this->rows($part.'_institution');
        $functions = $this->rows($part.'_function');
        $function = function (string $institution, string $account) use ($functions): ?string {
            $known = $this->functions[$institution] ?? null;
            $owners = array_values(array_unique(array_column(array_filter($functions, fn (array $r) => $r['account'] === $account), 'owner')));

            return $known !== null && ($owners === [] || in_array($known, $owners, true)) ? $known : ($owners[0] ?? $known);
        };
        // Kontozeilen mit Vorhaben sind Summen der Vorhaben
        $isSum = fn (array $rows, array $row): bool => $row['project'] === null
            && array_filter($rows, fn (array $r) => $r['owner'] === $row['owner'] && $r['account'] === $row['account'] && $r['project'] !== null) !== [];

        if ($institutions === []) {
            foreach ($functions as $row) {
                if (! $isSum($functions, $row)) {
                    $this->add($part, $row, null, $row['owner']);
                }
            }

            return;
        }
        $withProjects = array_filter($institutions, fn (array $r) => $r['project'] !== null) !== [];
        if ($withProjects || array_filter($functions, fn (array $r) => $r['project'] !== null) === []) {
            foreach ($institutions as $row) {
                if (! $isSum($institutions, $row)) {
                    $this->add($part, $row, $row['owner'], $function($row['owner'], $row['account']));
                }
            }

            return;
        }
        $groups = [];
        foreach ($institutions as $row) {
            $groups[$function($row['owner'], $row['account']).'|'.$row['account']][] = $row;
        }
        foreach ($groups as $key => $rows) {
            [$owner, $account] = explode('|', $key);
            $projects = array_values(array_filter($functions, fn (array $r) => $r['owner'] === $owner && $r['account'] === $account && $r['project'] !== null));
            $assignment = $this->distribute($projects, $rows);
            if ($assignment === null) {
                if ($projects !== []) {
                    $this->findings[] = Finding::warning('Investitionen', $account, 'Die Vorhaben lassen sich nicht eindeutig den Institutionen zuordnen. Übernommen ist nur die Summe je Konto.');
                }
                foreach ($rows as $row) {
                    $this->add($part, $row, $row['owner'], $owner === '' ? null : $owner);
                }

                continue;
            }
            foreach ($projects as $i => $project) {
                $this->add($part, $project, $rows[$assignment[$i]]['owner'], $owner);
            }
        }
    }

    /**
     * Vorhaben so auf Institutionen verteilen, dass jede Summe stimmt. Bei gleichwertigen Lösungen entscheidet der Name
     * des Standorts im Vorhaben.
     *
     * @param  list<Row>  $projects
     * @param  list<Row>  $rows
     * @return list<int>|null
     */
    private function distribute(array $projects, array $rows): ?array
    {
        if ($projects === [] || count($rows) ** count($projects) > self::MAX_COMBINATIONS) {
            return null;
        }
        $targets = array_map(fn (array $r) => self::side($r['account'], $r['values']), $rows);
        $values = array_map(fn (array $p) => self::side($p['account'], $p['values']), $projects);
        $best = null;
        $bestScore = -1;
        $combinations = count($rows) ** count($projects);
        for ($n = 0; $n < $combinations; $n++) {
            $rest = $targets;
            $choice = [];
            $score = 0;
            $code = $n;
            foreach ($projects as $i => $project) {
                $target = $code % count($rows);
                $code = intdiv($code, count($rows));
                $choice[] = $target;
                $rest[$target] = array_map(fn (?int $open, ?int $value) => (int) $open - (int) $value, $rest[$target], $values[$i]);
                $score += $this->sameSite($rows[$target]['owner'], (string) $project['project']) ? 1 : 0;
            }
            $open = array_filter($rest, fn (array $r) => array_filter($r) !== []);
            if ($open === [] && $score > $bestScore) {
                $best = $choice;
                $bestScore = $score;
            }
        }

        return $best;
    }

    private function sameSite(string $institution, string $project): bool
    {
        $site = strtok($this->reader->names['project'][$project] ?? '', ', ');
        foreach (StatementReport::path('institution', $institution) as $code) {
            if ($site !== false && mb_strlen($site) > 3 && str_contains($this->reader->names['institution'][$code] ?? '', $site)) {
                return true;
            }
        }

        return false;
    }

    private function attachNotes(): void
    {
        $lost = 0;
        foreach ($this->reader->notes as $key => $note) {
            [$institution, $account, $project] = explode('|', $key);
            $match = null;
            foreach ($this->lines as $i => $line) {
                if (! in_array($line['section'], ['er', 'ir_vv', 'ir_fv'], true) || $line['institution_code'] !== $institution || $line['account_code'] !== $account) {
                    continue;
                }
                if ((string) $line['project_code'] === $project) {
                    $match = $i;
                    break;
                }
                $match ??= $i;
            }
            if ($match === null) {
                $lost++;
            } else {
                $previous = $this->lines[$match]['note'];
                $this->lines[$match]['note'] = mb_substr($previous === null ? $note : $previous.' '.$note, 0, 1000);
            }
        }
        if ($lost > 0) {
            $this->findings[] = Finding::warning('Begründungen', null, "{$lost} Begründungen gehören zu keiner Zeile und sind nicht übernommen.");
        }
    }
}
