<?php

namespace App\Statements;

use App\Models\Statement;
use FPDF;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Budget oder Jahresrechnung als PDF, im Aufbau des Formularsatzes (A4 quer). Zwei Umfänge: «figures» nur die Tabellen
 * mit Titelblatt und Inhalt, «full» das eingelesene Dokument, in dem die Tabellen durch die neu gerechneten ersetzt sind.
 *
 * @phpstan-import-type Table from StatementReport
 * @phpstan-import-type Row from StatementReport
 */
final class StatementPdf extends FPDF
{
    private const LEFT = 10.0;

    private const WIDTH = 277.0;

    private const BOTTOM = 196.0;

    private const ROW = 4.5;

    /** @var Table|null */
    private ?array $table = null;

    /** @var list<float> */
    private array $widths = [];

    private float $textWidth = 0.0;

    private ?int $number = null;

    private readonly StatementReport $report;

    public function __construct(private readonly Statement $statement)
    {
        parent::__construct('L', 'mm', 'A4');
        $this->report = new StatementReport($statement);
        $this->SetAutoPageBreak(false);
        $this->SetMargins(self::LEFT, 10, self::LEFT);
        $this->SetTitle(self::latin($statement->title().' '.$statement->entity));
        $this->SetCreator('EduKSX-Finance');
        $this->SetLineWidth(0.1);
        $this->SetDrawColor(120);
    }

    /** Nur Tabellen: Titelblatt, Inhalt, alle Ansichten */
    public static function figures(Statement $statement): string
    {
        $views = array_keys((new StatementReport($statement))->available());
        // erster Durchgang bestimmt die Seitenzahlen für das Inhaltsverzeichnis
        $starts = (new self($statement))->build($views, []);
        $pdf = new self($statement);
        $pdf->build($views, $starts);

        return (string) $pdf->Output('S');
    }

    /** Eingelesenes Dokument mit neu gerechneten Tabellen */
    public static function full(Statement $statement): string
    {
        $disk = Storage::disk((string) config('finance.disk'));
        $original = $disk->get($statement->storage_path) ?? throw new RuntimeException('Das eingelesene PDF ist nicht mehr vorhanden.');
        $directory = sys_get_temp_dir().'/finance-'.Str::uuid7();
        if (! mkdir($directory, 0700)) {
            throw new RuntimeException('Der Arbeitsordner lässt sich nicht anlegen.');
        }
        try {
            file_put_contents("{$directory}/original.pdf", $original);
            $views = (new StatementReport($statement))->available();
            $tables = new self($statement);
            $parts = [];
            $kept = [];
            $rendered = [];
            foreach (self::sections($statement->page_map) as [$section, $from, $to, $number]) {
                if ($section !== null && isset($rendered[$section])) {
                    continue;   // Tabelle steht im Original auf getrennten Seiten und ist schon vollständig ausgegeben
                }
                if ($section !== null && isset($views[$section])) {
                    $rendered[$section] = true;
                    $first = $tables->PageNo() + 1;
                    $tables->number = $number;
                    $tables->render($section);
                    $parts[] = ["{$directory}/tabellen.pdf", $first.'-'.$tables->PageNo()];
                } else {
                    $parts[] = ["{$directory}/original.pdf", "{$from}-{$to}"];
                    $kept[] = $from === $to ? (string) $from : "{$from}–{$to}";
                }
            }
            if ($tables->PageNo() > 0) {
                file_put_contents("{$directory}/tabellen.pdf", (string) $tables->Output('S'));
            }
            if ($statement->edited_at !== null) {
                $notice = new self($statement);
                $notice->notice($kept);
                file_put_contents("{$directory}/hinweis.pdf", (string) $notice->Output('S'));
                array_unshift($parts, ["{$directory}/hinweis.pdf", '1']);
            }
            PdfTools::merge($parts, "{$directory}/neu.pdf");
            $content = file_get_contents("{$directory}/neu.pdf");

            return $content === false ? throw new RuntimeException('Das PDF lässt sich nicht lesen.') : $content;
        } finally {
            array_map(unlink(...), glob("{$directory}/*") ?: []);
            rmdir($directory);
        }
    }

    /**
     * Aufeinanderfolgende Seiten mit demselben Inhalt.
     *
     * @param  list<array{section: string|null, number: int|null}>  $pages
     * @return list<array{string|null, int, int, int|null}> Ansicht, erste und letzte Seite, gedruckte Zahl der ersten Seite
     */
    private static function sections(array $pages): array
    {
        $out = [];
        foreach ($pages as $i => $page) {
            $last = count($out) - 1;
            if ($last >= 0 && $out[$last][0] === $page['section']) {
                $out[$last][2] = $i + 1;
            } else {
                $out[] = [$page['section'], $i + 1, $i + 1, $page['number']];
            }
        }

        return $out;
    }

    public function Header(): void
    {
        $this->SetY(8);
        $this->SetFont('Helvetica', '', 7.5);
        $this->SetTextColor(0);
        $this->Cell(self::WIDTH / 2, 4, self::latin($this->statement->entity));
        $this->Cell(self::WIDTH / 2, 4, self::latin($this->statement->title()), 0, 1, 'R');
        if ($this->table === null) {
            return;
        }
        $this->Ln(3);
        $this->SetFont('Helvetica', 'B', 14);
        $this->Cell(self::WIDTH, 7, self::latin($this->table['title']), 0, 1);
        $this->Ln(1);
        $this->tableHead();
    }

    public function Footer(): void
    {
        $this->SetY(-10);
        $this->SetFont('Helvetica', '', 7);
        $this->SetTextColor(0);
        $edited = $this->statement->edited_at;
        $this->Cell(self::WIDTH / 2, 4, $edited === null ? '' : self::latin('Entwurf, bearbeitet am '.$edited->timezone('Europe/Zurich')->format('d.m.Y')));
        $this->Cell(self::WIDTH / 2, 4, 'Seite '.($this->number ?? $this->PageNo()), 0, 0, 'R');
        if ($this->number !== null) {
            $this->number++;
        }
    }

    /**
     * @param  list<string>  $views
     * @param  array<string, int>  $starts
     * @return array<string, int> Ansicht → Seite
     */
    private function build(array $views, array $starts): array
    {
        $this->AddPage();
        $this->SetY(70);
        $this->SetFont('Helvetica', 'B', 28);
        $this->Cell(self::WIDTH, 14, self::latin($this->statement->title()), 0, 1);
        $this->SetFont('Helvetica', '', 16);
        $this->Cell(self::WIDTH, 10, self::latin($this->statement->entity), 0, 1);
        $this->Ln(6);
        $this->SetFont('Helvetica', '', 9);
        $this->MultiCell(180, 5, self::latin($this->statement->edited_at === null
            ? 'Tabellen nach HRM2, Formularsatz des Gemeindeamts Kanton Zürich. Ohne Bericht und Anträge.'
            : 'Entwurf mit bearbeiteten Zahlen. Ohne Bericht und Anträge. Beschlüsse und Unterschriften gelten nur für das ursprüngliche Dokument.'));
        $this->AddPage();
        $this->SetY(18);
        $this->SetFont('Helvetica', 'B', 14);
        $this->Cell(self::WIDTH, 9, 'Inhalt', 0, 1);
        $this->SetFont('Helvetica', '', 9);
        foreach ($views as $view) {
            [$title, $subtitle] = StatementReport::VIEWS[$view];
            $link = $this->AddLink();
            $this->SetLink($link, 0, $starts[$view] ?? 1);
            $this->Cell(250, 6, self::latin("{$title}, {$subtitle}"), 'B', 0, 'L', false, $link);
            $this->Cell(27, 6, (string) ($starts[$view] ?? ''), 'B', 1, 'R', false, $link);
        }
        $pages = [];
        foreach ($views as $view) {
            $pages[$view] = $this->PageNo() + 1;
            $this->render($view);
        }

        return $pages;
    }

    /** @param  list<string>  $kept  unveränderte Seiten des eingelesenen Dokuments */
    private function notice(array $kept): void
    {
        $this->AddPage();
        $this->SetY(30);
        $this->SetFont('Helvetica', 'B', 18);
        $this->Cell(self::WIDTH, 10, 'Entwurf mit bearbeiteten Zahlen', 0, 1);
        $this->Ln(3);
        $this->SetFont('Helvetica', '', 10);
        $this->MultiCell(200, 5.5, self::latin('Die Tabellen in diesem Dokument sind neu gerechnet. Bericht, Anträge, Beschlüsse, Unterschriften, Finanzplan und die übrigen Seiten des Anhangs stammen unverändert aus dem eingelesenen Dokument und beziehen sich auf die ursprünglichen Zahlen.'));
        $this->Ln(3);
        $this->MultiCell(200, 5.5, self::latin('Unveränderte Seiten im eingelesenen Dokument: '.implode(', ', $kept).'.'));
    }

    private function render(string $view): void
    {
        $table = $this->report->table($view);
        if (! str_ends_with($view, '_dimension')) {
            $this->renderTable($table);

            return;
        }
        // je Institution eine Tabelle, wie im Formularsatz
        $rows = [];
        foreach ($table['rows'] as $row) {
            if ($row['type'] === 'group' && $row['level'] === 0) {
                $rows[(string) $row['code']] = [];
            }
            $rows[(string) array_key_last($rows)][] = $row;
        }
        foreach ($rows as $institution => $part) {
            $this->renderTable(['subtitle' => "Institution {$institution} mit Dimensionen", 'rows' => $part] + $table);
        }
    }

    /** @param  Table  $table */
    private function renderTable(array $table): void
    {
        $this->table = $table;
        $isNotes = str_starts_with($table['key'], 'notes_');
        $count = count($this->table['columns']);
        $width = $isNotes ? 23.0 : ($count > 3 ? 25.0 : 32.0);
        $this->textWidth = $isNotes ? 100.0 : 0.0;
        $this->widths = [17.0, self::WIDTH - 17 - $count * $width - $this->textWidth, ...array_fill(0, $count, $width)];
        $this->AddPage();
        $rows = $this->table['rows'];
        foreach ($rows as $i => $row) {
            // Überschrift nicht allein am Seitenende
            $next = $rows[$i + 1] ?? null;
            $this->tableRow($row, $row['type'] === 'group' && $next !== null ? self::ROW : 0.0);
        }
        // Fusszeile der letzten Seite gehört noch zu dieser Tabelle; danach keine Tabellenköpfe mehr
        $this->table = null;
    }

    private function tableHead(): void
    {
        if ($this->table === null) {
            return;
        }
        $columns = $this->table['columns'];
        $this->SetFont('Helvetica', 'B', 8);
        $this->SetFillColor(236);
        $first = $this->widths[0] + $this->widths[1];
        if ($columns[0]['group'] !== null) {
            $this->Cell($first, 5, self::latin($this->table['subtitle']), 0, 0, 'L', true);
            for ($i = 0; $i < count($columns); $i += 2) {
                $this->Cell($this->widths[$i + 2] * 2, 5, self::latin((string) $columns[$i]['group']), 0, 0, 'R', true);
            }
            $this->Ln();
            $this->Cell($first, 5, '', 0, 0, 'L', true);
        } else {
            $this->Cell($first, 5, self::latin($this->table['subtitle']), 0, 0, 'L', true);
        }
        foreach ($columns as $i => $column) {
            $this->Cell($this->widths[$i + 2], 5, self::latin($column['label']), 0, 0, 'R', true);
        }
        if ($this->textWidth > 0) {
            $this->Cell($this->textWidth, 5, self::latin('  Begründung'), 0, 0, 'L', true);
        }
        $this->Ln(6.5);
    }

    /** @param  Row  $row */
    private function tableRow(array $row, float $reserve): void
    {
        $bold = in_array($row['type'], ['group', 'total', 'subtotal'], true);
        $size = $row['type'] === 'project' ? 7.0 : 7.5;
        $this->SetFont('Helvetica', $bold ? 'B' : '', $size);
        $names = $this->wrap(self::latin($row['name']), $this->widths[1] - 2);
        $this->SetFont('Helvetica', '', 7.5);
        $notes = $this->textWidth > 0 ? $this->wrap(self::latin((string) ($row['note'] ?? '')), $this->textWidth - 5) : [];
        $lines = max(count($names), count($notes), 1);
        $gap = $row['type'] === 'group' || $row['type'] === 'total' ? 1.0 : 0.0;
        if ($this->GetY() + $gap + $lines * self::ROW + $reserve > self::BOTTOM) {
            $this->AddPage();
        } else {
            $this->Ln($gap);
        }
        $this->SetFont('Helvetica', $bold ? 'B' : '', $size);
        $border = $row['type'] === 'total' ? 'T' : 0;
        $y = $this->GetY();
        $this->Cell($this->widths[0], self::ROW, self::latin((string) $row['code']), $border);
        $this->Cell($this->widths[1], self::ROW, $names[0] ?? '', $border);
        foreach ($row['cells'] as $i => $value) {
            $text = is_int($value) ? number_format($value / 100, 2, '.', "'") : (string) $value;
            $this->Cell($this->widths[$i + 2] ?? 20.0, self::ROW, $text, $border, 0, 'R');
        }
        foreach (array_slice($names, 1) as $i => $name) {
            $this->SetXY(self::LEFT + $this->widths[0], $y + ($i + 1) * self::ROW);
            $this->Cell($this->widths[1], self::ROW, $name);
        }
        $this->SetFont('Helvetica', '', 7.5);
        foreach ($notes as $i => $note) {
            $this->SetXY(self::LEFT + self::WIDTH - $this->textWidth + 2, $y + $i * self::ROW);
            $this->Cell($this->textWidth - 2, self::ROW, $note);
        }
        $this->SetXY(self::LEFT, $y + $lines * self::ROW);
    }

    /** @return list<string> */
    private function wrap(string $text, float $width): array
    {
        $lines = [];
        $line = '';
        foreach (explode(' ', $text) as $word) {
            $candidate = $line === '' ? $word : "{$line} {$word}";
            if ($line !== '' && $this->GetStringWidth($candidate) > $width) {
                $lines[] = $line;
                $line = $word;
            } else {
                $line = $candidate;
            }
        }

        return $line === '' ? $lines : [...$lines, $line];
    }

    /** Die Standardschriften des PDF kennen nur Windows-1252. */
    private static function latin(string $text): string
    {
        $text = str_replace(["\u{2010}", "\u{2011}", "\u{2212}", "\u{202F}", "\u{2009}"], ['-', '-', '-', ' ', ' '], $text);

        return mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
    }
}
