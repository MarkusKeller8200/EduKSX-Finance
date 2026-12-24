<?php

namespace App\Statements;

use App\Enums\StatementKind;
use App\Finance\Excel\Finding;
use RuntimeException;

/**
 * Liest Budget und Jahresrechnung aus dem PDF nach dem Formularsatz «Schulgemeinde» des Gemeindeamts Kanton Zürich.
 * Erkannt wird über Überschriften und die rechten Kanten der Spalten, nicht über feste Seitenzahlen. Seiten ohne
 * erkannte Tabelle (Bericht, Anträge, Anhang) bleiben beim Original.
 *
 * @phpstan-import-type Word from PdfTools
 *
 * @phpstan-type Values array{int|null, int|null, int|null, int|null, int|null, int|null}
 */
final class StatementPdfReader
{
    private const AMOUNT = "/^-?[\\d'’]+\\.\\d\\d$|^-$|^0$/u";

    /** Beträge der gestuften Ausweise sind teils auf Franken gerundet */
    private const ROUNDED = "/^-?[\\d'’]+(\\.\\d\\d)?$|^-$/u";

    public StatementKind $kind;

    public int $year;

    public string $entity;

    /** @var list<array{section: string|null, number: int|null}> */
    public array $pageMap = [];

    /** @var array<string, array<string, string>> Schema → Code → Bezeichnung */
    public array $names = ['institution' => [], 'function' => [], 'dimension' => [], 'account' => [], 'project' => [], 'balance' => []];

    /** @var array<string, array<string, array{owner: string, account: string, project: string|null, values: Values}>> Ansicht → Zeilen */
    public array $rows = [];

    /** @var array<string, array<string, Values>> Ansicht → Code → gedruckte Summe */
    public array $totals = [];

    /** @var array<string, array{int|null, int|null, int|null}> Sachgruppe → gedruckte Summe aus dem gestuften Erfolgsausweis */
    public array $steps = [];

    /** @var array<string, array{int|null, int|null, int|null}> Angaben, siehe StatementAnnex::inputs() */
    public array $inputs = [];

    /** @var array<string, array{0: int, 1?: int|null, 2?: int|null}> Geldflussrechnung: Jahr und Vorjahr */
    public array $cash = [];

    /** @var array<string, list<string|null>> gedruckte Kennzahlen ohne Einheit */
    public array $ratios = [];

    /** @var array<string, list<int>> gedruckte Summen: Steuerertrag, Abschreibungen, Haushaltsgleichgewicht */
    public array $printed = [];

    private int $cashRow = 0;

    /** @var array<string, string> «Institution|Konto|Vorhaben» → Begründung */
    public array $notes = [];

    /** @var list<Finding> */
    public array $findings = [];

    private string $owner = '';

    private ?string $account = null;

    /** @var list<float> rechte Kanten der Spalten */
    private array $columns = [];

    private ?string $view = null;

    public static function read(string $path): self
    {
        $reader = new self;
        $pages = PdfTools::pages($path);
        $reader->readTitle($pages);
        foreach ($pages as $i => $rows) {
            $reader->readPage($rows, $i + 1);
        }
        if (($reader->rows['er_institution'] ?? []) === []) {
            throw new RuntimeException('Im PDF wurde keine Erfolgsrechnung «Einzelkonten nach Institutionen» gefunden.');
        }

        return $reader;
    }

    /** @param  list<list<list<Word>>>  $pages */
    private function readTitle(array $pages): void
    {
        $titles = [];
        foreach ($pages as $rows) {
            foreach (array_slice($rows, 0, 3) as $row) {
                if (preg_match('/^(\S.+?) (Budget|Jahresrechnung) ?(20\d\d)$/u', self::text($row), $m) === 1) {
                    $titles[$m[0]] = ($titles[$m[0]] ?? 0) + 1;
                }
            }
        }
        if ($titles === []) {
            throw new RuntimeException('Das PDF ist weder ein Budget noch eine Jahresrechnung nach dem Formularsatz des Kantons Zürich.');
        }
        arsort($titles);
        preg_match('/^(\S.+?) (Budget|Jahresrechnung) ?(20\d\d)$/u', (string) array_key_first($titles), $m);
        $this->entity = mb_substr($m[1] ?? '', 0, 200);
        $this->kind = ($m[2] ?? '') === 'Budget' ? StatementKind::Budget : StatementKind::Accounts;
        $this->year = (int) ($m[3] ?? 0);
    }

    /** @param  list<list<Word>>  $rows */
    private function readPage(array $rows, int $page): void
    {
        $texts = array_map(self::text(...), $rows);
        $number = null;
        foreach (array_slice($texts, -2) as $text) {
            if (preg_match('/Seite (\d+)$/', $text, $m) === 1) {
                $number = (int) $m[1];
            }
        }
        $previous = $this->view;
        $this->view = $this->detect($texts, $previous, $rows);
        if ($this->view !== $previous) {
            $this->owner = '';
            $this->account = null;
        }
        match (true) {
            $this->view === null, str_ends_with($this->view, '_total') => null,
            in_array($this->view, ['ir_vv_groups', 'ir_fv_groups', 'financing', 'balance_summary'], true) => null,   // werden berechnet
            $this->view === 'er_steps' => $this->readSteps($rows),
            in_array($this->view, StatementAnnex::VIEWS, true) => $this->readAnnex($rows, $texts),
            str_starts_with($this->view, 'notes') => $this->readNotes($rows, $page),
            $this->view === 'balance' => $this->readBalance($rows),
            default => $this->readAccounts($rows, $texts, $page),
        };
        $this->pageMap[] = ['section' => $this->view, 'number' => $number];
    }

    /**
     * @param  list<string>  $texts
     * @param  list<list<Word>>  $rows
     */
    private function detect(array $texts, ?string $previous, array $rows): ?string
    {
        $head = implode("\n", array_slice($texts, 0, 9));
        $has = fn (string $needle): bool => str_contains($head, $needle);
        $annex = $this->detectAnnex(array_slice($texts, 0, 9), $texts);
        if ($annex !== null) {
            return $annex;
        }
        if ($has('Gestufter Erfolgsausweis')) {
            return 'er_steps';
        }
        if (preg_match('/^Finanzierung$/m', $head) === 1 && $has('Gesamthaushalt')) {
            return 'financing';
        }
        if (($has('Erläuterungen') || $has('Begründung')) && $has('Betrag') && ($has('Institutionelle Gliederung') || $has('Einzelkonten nach Institution'))) {
            return match (true) {
                $has('Investitionsrechnung') => 'notes_ir',
                $has('Erfolgsrechnung'), ! str_starts_with((string) $previous, 'notes_') => 'notes_er',
                default => $previous,   // Fortsetzung ohne Titel
            };
        }
        if ($has('Bilanz') || $previous === 'balance') {
            $dates = preg_match('/01\.01\.\d{4} 31\.12\.\d{4}( Veränderung)?/u', $head, $m);
            if ($dates === 1 && ($has('Aktiven') || $has('Passiven') || in_array($previous, ['balance', 'balance_summary'], true))) {
                return isset($m[1]) ? 'balance' : 'balance_summary';
            }
            if ($previous === 'balance' && isset($rows[1][0]) && preg_match('/^[12]\d{0,3}(\.\d\d)?$/', $rows[1][0]['text']) === 1) {
                return 'balance';   // Fortsetzung ohne Spaltentitel
            }
        }
        $part = match (true) {
            $has('Investitionsrechnung Verwaltungsvermögen') => 'ir_vv',
            $has('Investitionsrechnung Finanzvermögen') => 'ir_fv',
            $has('Erfolgsrechnung') => 'er',
            default => null,
        };
        if ($part === null) {
            return null;
        }

        return match (true) {
            $has(', Sachgruppen') => $part.'_groups',
            $has('mit Dimensionen') => $part.'_dimension',
            $has('Einzelkonten nach Institution') => $part.'_institution',
            $has('Einzelkonten nach Funktionen') => $part.'_function',
            $has('(Funktionale Gliederung)') => $part.'_function_total',
            $has('Institutionelle Gliederung') => $part.'_institution_total',
            default => null,
        };
    }

    /**
     * Tabellen, die gerechnet werden. Titel müssen allein auf ihrer Zeile stehen, damit Inhaltsverzeichnis und Bericht
     * nicht dazugehören.
     *
     * @param  list<string>  $head
     * @param  list<string>  $texts
     */
    private function detectAnnex(array $head, array $texts): ?string
    {
        if (preg_grep('/^Inhalt(sverzeichnis)?$/', $head) !== []) {
            return null;
        }
        $title = fn (string $pattern): bool => preg_grep('/^'.$pattern.'( |$)/u', array_slice($head, 1)) !== [];
        // Beide Teile auf einer Seite: Die Kennzahlen über mehrere Jahre stammen aus dem Finanzplan und bleiben beim Original
        $plan = preg_grep('/^Eigenkapitalquote/u', $texts) !== [];

        return match (true) {
            $this->kind === StatementKind::Budget && $title('Steuerertrag und Steuerfuss') => 'taxes',
            $title('Haushaltsgleichgewicht') && $title('Ausgleich des Budgets') && ! $plan => 'balanced_budget',
            $this->kind === StatementKind::Accounts && $title('Geldflussrechnung - indirekte Methode') => 'cash_flow',
            $this->kind === StatementKind::Accounts && $title('Eigenkapitalnachweis') => 'equity',
            $this->kind === StatementKind::Budget && $title('Abschreibungen und Wertberichtigungen des Verwaltungsvermögens') => 'depreciation',
            $title('Finanzkennzahlen') => 'key_figures',
            default => null,
        };
    }

    /**
     * Angaben übernehmen und gedruckte Ergebnisse für die Kontrolle merken.
     *
     * @param  list<list<Word>>  $rows
     * @param  list<string>  $texts
     */
    private function readAnnex(array $rows, array $texts): void
    {
        foreach ($rows as $i => $row) {
            $text = $texts[$i] ?? '';
            if ($this->view === 'cash_flow') {
                $this->readCashRow($row);

                continue;
            }
            $amounts = self::numbers($row);
            foreach (match ($this->view) {
                'key_figures' => ['population' => '/^Anzahl Einwohner/u', 'tax_rate' => '/^Steuerfuss/u', 'tax_power' => '/^Steuerkraft/u'],
                'balanced_budget' => $this->kind === StatementKind::Budget ? ['financial_assets' => '/^Finanzvermögen per/u', 'debt' => '/^(\.\/\. )?Fremdkapital per/u'] : [],
                default => [],
            } as $key => $pattern) {
                if (preg_match($pattern, $text) === 1 && $amounts !== []) {
                    $values = array_map(fn (?string $v) => $v === null ? null : (int) round((float) $v * 100), $amounts);
                    $this->inputs[$key] ??= $this->view === 'key_figures' ? [$values[0], $values[1] ?? null, $values[2] ?? null] : [null, null, end($values)];
                }
            }
            foreach (match ($this->view) {
                'key_figures' => ['self_financing' => '/^Selbstfinanzierungsgrad/u', 'interest' => '/^Zinsbelastungsanteil/u', 'debt_quotient' => '/^Nettoverschuldungsquotient/u', 'debt_per_person' => '/^Nettoschuld I/u'],
                default => [],
            } as $key => $pattern) {
                if (preg_match($pattern, $text) === 1 && count($amounts) >= 3) {
                    $this->ratios[$key] ??= array_slice($amounts, 0, 3);
                }
            }
            foreach (match ($this->view) {
                'taxes' => ['Gesamtaufwand' => 2, 'Ertrag ohne ordentliche Steuern Rechnungsjahr' => 2, 'Steuerertrag Rechnungsjahr' => 2],
                'depreciation' => ['Total' => 3, 'Aufwand für Abschreibungen und Wertberichtigungen' => 3],
                'balanced_budget' => ['Zulässiger Aufwandüberschuss bei einer Nettoschuld' => 1],
                default => [],
            } as $label => $count) {
                if (preg_match('/^'.$label.'( |$)/u', $text) === 1 && count($amounts) >= $count) {
                    $this->printed["{$this->view}:{$label}"] ??= array_map(fn (?string $v) => (int) round((float) $v * 100), array_slice($amounts, -$count));
                }
            }
        }
    }

    /** @param  list<Word>  $row */
    private function readCashRow(array $row): void
    {
        while ($row !== [] && in_array($row[0]['text'], ['+', '-', '+/-', '=', '–'], true)) {
            array_shift($row);
        }
        $amounts = [];
        while ($row !== [] && preg_match(self::AMOUNT, end($row)['text']) === 1) {
            array_unshift($amounts, self::cents((string) array_pop($row)['text']));
        }
        $patterns = StatementAnnex::cashPatterns();
        for ($i = $this->cashRow; $amounts !== [] && $i < count($patterns); $i++) {
            if (preg_match($patterns[$i][1].'u', self::text($row)) === 1) {
                $this->cash[$patterns[$i][0]] = [$amounts[0], $amounts[1] ?? null];
                $this->inputs['cash_'.$patterns[$i][0]] = [null, null, $amounts[1] ?? null];
                $this->cashRow = $i + 1;

                return;
            }
        }
    }

    /**
     * Zahlen am Schluss einer Zeile, ohne Einheiten; ein Strich steht für «nicht vorhanden».
     *
     * @param  list<Word>  $row
     * @return list<string|null>
     */
    private static function numbers(array $row): array
    {
        $out = [];
        foreach (array_reverse($row) as $word) {
            $text = str_replace(["'", '’', '%'], '', $word['text']);
            if (in_array($word['text'], ['%', 'Fr.', 'CHF'], true)) {
                continue;
            }
            if (! in_array($text, ['-', '–'], true) && ! is_numeric($text)) {
                break;
            }
            array_unshift($out, is_numeric($text) ? $text : null);
        }

        return $out;
    }

    /**
     * Einzelkonten nach Institutionen, Funktionen oder Dimensionen: Gliederung, Konto, Vorhaben.
     *
     * @param  list<list<Word>>  $rows
     * @param  list<string>  $texts
     */
    private function readAccounts(array $rows, array $texts, int $page): void
    {
        $view = (string) $this->view;
        $scheme = str_ends_with($view, '_function') ? 'function' : (str_ends_with($view, '_dimension') ? 'dimension' : 'institution');
        $institution = '';
        if ($scheme === 'dimension') {
            preg_match('/Institution (\d{4}) mit Dimensionen/', implode("\n", $texts), $m);
            $institution = $m[1] ?? '';
        }
        $body = false;
        $last = null;
        $nameX = 0.0;
        foreach ($rows as $row) {
            $edges = array_values(array_filter($row, fn (array $w) => in_array($w['text'], ['Aufwand', 'Ertrag', 'Ausgaben', 'Einnahmen'], true)));
            if (count($edges) === 6) {
                $this->columns = array_column($edges, 'right');
                $body = true;

                continue;
            }
            if (! $body) {
                continue;
            }
            [$code, $name, $values, $x] = $this->split($row, self::AMOUNT);
            if ($code !== null && $row[0]['x'] > 150) {
                continue;   // Totalzeile, die mit einem Betrag beginnt
            }
            if ($code === null) {
                // zweite Zeile einer langen Bezeichnung
                if ($last !== null && $values === self::blank() && abs($row[0]['x'] - $nameX) < 4) {
                    $this->names[$last[0]][$last[1]] = self::join($this->names[$last[0]][$last[1]], self::text($row));
                }

                continue;
            }
            $nameX = $x;
            $isAccount = preg_match('/^\d{4}\.\d\d$/', $code) === 1 || ($scheme === 'dimension' && strlen($code) === 4 && $code !== $institution);
            if (preg_match('/^[A-Z]{2,5}\d{3,}$/', $code) === 1) {
                if ($this->account === null) {
                    continue;
                }
                $this->name('project', $code, $name);
                $last = ['project', $code];
                $this->add($view, $this->owner, $this->account, $code, $values);
            } elseif ($isAccount) {
                $this->account = $code;
                $this->name('account', $code, $name);
                $last = ['account', $code];
                $this->add($view, $this->owner, $code, null, $values);
            } elseif (preg_match('/^\d{1,4}$/', $code) === 1) {
                if ($scheme === 'dimension') {
                    if ($code === $institution) {
                        continue;
                    }
                    $code = $institution.'/'.$code;
                }
                if ($scheme === 'dimension' || strlen($code) === 4) {
                    $this->owner = $code;
                    $this->account = null;
                }
                $this->name($scheme, $code, $name);
                $last = [$scheme, $code];
                $this->totals[$view][$code] = $values;
            } else {
                $this->warn($page, "Zeile nicht erkannt: {$code} {$name}");
            }
        }
    }

    /** @param  Values  $values */
    private function add(string $view, string $owner, string $account, ?string $project, array $values): void
    {
        $key = implode('|', [$owner, $account, (string) $project]);
        $this->rows[$view][$key] = [
            'owner' => $owner, 'account' => $account, 'project' => $project,
            'values' => $values,
        ];
    }

    /** @param  list<list<Word>>  $rows */
    private function readBalance(array $rows): void
    {
        $last = null;
        $nameX = 0.0;
        foreach ($rows as $row) {
            if (preg_match('/01\.01\.\d{4}/', self::text($row)) === 1) {
                $this->columns = array_map(fn (array $w) => $w['right'], array_slice($row, -3));

                continue;
            }
            [$code, $name, $values, $x] = $this->split($row, self::AMOUNT);
            if ($code === null) {
                if ($last !== null && $values === self::blank() && abs($row[0]['x'] - $nameX) < 4) {
                    $this->names['balance'][$last] = self::join($this->names['balance'][$last], self::text($row));
                }

                continue;
            }
            if (preg_match('/^[12]\d{0,3}(\.\d\d)?$/', $code) !== 1) {
                continue;
            }
            $nameX = $x;
            $last = $code;
            $this->name('balance', $code, $name);
            // gespeichert wird zuerst der Stand am Ende des Jahres
            $values = [$values[1], $values[0], null, null, null, null];
            if (strlen($code) === 7) {
                $this->rows['balance'][$code] = ['owner' => '', 'account' => $code, 'project' => null, 'values' => $values];
            } else {
                $this->totals['balance'][$code] = $values;
            }
        }
    }

    /** @param  list<list<Word>>  $rows */
    private function readSteps(array $rows): void
    {
        foreach ($rows as $row) {
            if (preg_match('/^[34]\d$/', $row[0]['text']) !== 1) {
                continue;
            }
            // drei Beträge am rechten Rand; leere Zellen bei leeren Sachgruppen zählen nicht als Prüfung
            $values = [];
            foreach (array_slice($row, -3) as $word) {
                if (preg_match(self::ROUNDED, $word['text']) === 1) {
                    $values[] = self::cents($word['text']);
                }
            }
            if (count($values) === 3) {
                $this->steps[$row[0]['text']] = $values;
            }
        }
    }

    /**
     * Begründungen der Abweichungen: Der Text beginnt unter «Erläuterungen» bzw. «Begründung».
     *
     * @param  list<list<Word>>  $rows
     */
    private function readNotes(array $rows, int $page): void
    {
        $textX = null;
        $last = null;
        $body = false;
        foreach ($rows as $row) {
            if (! $body) {
                foreach ($row as $word) {
                    if (in_array($word['text'], ['Erläuterungen', 'Begründung'], true) && $word['x'] > 300) {
                        $textX = $word['x'];
                    }
                }
                $body = $textX !== null && preg_match('/\bBetrag\b/', self::text($row)) === 1;

                continue;
            }
            if (preg_match('/^Seite \d+$/', self::text($row)) === 1) {
                continue;
            }
            $words = array_filter($row, fn (array $w) => $w['x'] >= $textX - 3);
            $text = self::text(array_values($words));
            $code = $row[0]['text'];
            $amounts = array_filter(array_slice($row, 1), fn (array $w) => $w['x'] < $textX - 3 && preg_match(self::AMOUNT, $w['text']) === 1);
            if ($row[0]['x'] >= $textX - 3) {
                $code = '';   // Fortsetzung der Begründung, auch wenn sie mit einer Kontonummer beginnt
            }
            if (preg_match('/^(\d{4})(\.00)?$/', $code, $m) === 1 && $amounts === []) {
                $this->owner = $m[1];
                $this->account = null;
                $last = null;
            } elseif (preg_match('/^\d{4}\.\d\d$/', $code) === 1) {
                $this->account = $code;
                $last = $this->owner.'|'.$code.'|';
            } elseif (preg_match('/^[A-Z]{2,5}\d{3,}$/', $code) === 1) {
                $last = $this->owner.'|'.$this->account.'|'.$code;
            } elseif (preg_match('/^\d{1,3}$/', $code) === 1) {
                $last = null;

                continue;
            }
            if ($last !== null && $text !== '') {
                $this->notes[$last] = mb_substr(self::join($this->notes[$last] ?? '', $text), 0, 1000);
            }
        }
        if ($textX === null) {
            $this->warn($page, 'Spalte mit den Begründungen nicht gefunden.');
        }
    }

    /**
     * Zeile in Code, Bezeichnung und Beträge zerlegen.
     *
     * @param  list<Word>  $row
     * @return array{string|null, string, Values, float}
     */
    private function split(array $row, string $pattern): array
    {
        $values = self::blank();
        $code = null;
        $label = [];
        $x = 0.0;
        foreach ($row as $i => $word) {
            if ($i === 0 && preg_match('/^(\d{1,4}(\.\d\d)?|[A-Z]{2,5}\d{3,})$/', $word['text']) === 1) {
                $code = $word['text'];

                continue;
            }
            if (preg_match($pattern, $word['text']) === 1) {
                $column = $this->column($word['right']);
                if ($column !== null) {
                    $values[$column] = self::cents($word['text']);

                    continue;
                }
            }
            if ($label === []) {
                $x = $word['x'];
            }
            $label[] = $word;
        }

        return [$code, self::text($label), $values, $x];
    }

    /** @return int<0, 5>|null */
    private function column(float $right): ?int
    {
        $best = null;
        $distance = 25.0;
        foreach ($this->columns as $i => $edge) {
            if (abs($edge - $right) < $distance && $i <= 5) {
                $distance = abs($edge - $right);
                $best = $i;
            }
        }

        return $best;
    }

    private function name(string $scheme, string $code, string $name): void
    {
        $this->names[$scheme][$code] = mb_substr($name === '' ? $code : $name, 0, 300);
    }

    private function warn(int $page, string $message): void
    {
        $this->findings[] = Finding::warning("Seite {$page}", null, $message);
    }

    /** @param  list<Word>  $words */
    private static function text(array $words): string
    {
        return implode(' ', array_column($words, 'text'));
    }

    private static function join(string $first, string $second): string
    {
        // «Erwerbsausfallentschädigungen und Unfall-» + «/Krankentaggeld»
        return $first === '' || str_starts_with($second, '/') ? $first.$second : $first.' '.$second;
    }

    private static function cents(string $text): int
    {
        return $text === '-' ? 0 : (int) round((float) str_replace(["'", '’'], '', $text) * 100);
    }

    /** @return Values */
    public static function blank(): array
    {
        return [null, null, null, null, null, null];
    }
}
