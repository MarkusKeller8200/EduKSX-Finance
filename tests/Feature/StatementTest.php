<?php

namespace Tests\Feature;

use App\Enums\StatementKind;
use App\Models\Organization;
use App\Models\Statement;
use App\Models\StatementCode;
use App\Models\StatementInput;
use App\Models\StatementLine;
use App\Models\User;
use App\Statements\StatementPdf;
use App\Statements\StatementReport;
use App\Statements\StatementService;
use App\Statements\StatementWorkbook;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;
use ZipArchive;

/**
 * Budget und Jahresrechnung der Schulgemeinde: einlesen, bearbeiten, ausgeben. Alle Zahlen und Namen sind erfunden. Das
 * PDF zum Einlesen entsteht aus der eigenen Ausgabe, damit kein echtes Dokument im Repository liegt.
 */
final class StatementTest extends TestCase
{
    use RefreshDatabase;

    private const NAMES = [
        'institution' => ['1' => 'Schulbetrieb', '11' => 'Schule Ahorn', '1110' => 'Schulbetrieb Ahorn', '12' => 'Schule Birke', '1210' => 'Schulbetrieb Birke', '18' => 'Hausdienste', '1800' => 'Hausdienste', '9' => 'Finanzen', '90' => 'Finanzen', '9000' => 'Gemeindesteuern', '9090' => 'Abschluss'],
        'function' => ['2' => 'Bildung', '21' => 'Obligatorische Schule', '213' => 'Sekundarstufe I', '2130' => 'Sekundarstufe I', '217' => 'Schulliegenschaften', '2170' => 'Schulliegenschaften', '9' => 'Finanzen und Steuern', '91' => 'Steuern', '910' => 'Steuern', '9100' => 'Gemeindesteuern', '99' => 'Nicht aufgeteilte Posten', '999' => 'Abschluss', '9999' => 'Abschluss'],
        'dimension' => ['1800/1' => 'Hausdienst Ahorn', '1800/2' => 'Hausdienst Birke'],
        'account' => ['3020.00' => 'Löhne der Lehrpersonen', '3104.00' => 'Lehrmittel', '3144.00' => 'Unterhalt Hochbauten, Gebäude', '3300.40' => 'Planmässige Abschreibungen Hochbauten VV', '4000.00' => 'Gemeindesteuern Rechnungsjahr natürliche Personen', '4260.00' => 'Rückerstattungen und Kostenbeteiligungen Dritter', '5040.00' => 'Hochbauten', '5060.00' => 'Mobilien'],
        'project' => ['INV00101' => 'Ahorn, Ersatz Beleuchtung Turnhalle und Aussenanlagen mit einer sehr langen Bezeichnung über zwei Zeilen', 'INV00102' => 'Birke, Tablets'],
        'balance' => ['1' => 'Aktiven', '10' => 'Finanzvermögen (FV)', '100' => 'Flüssige Mittel und kurzfristige Geldanlagen', '1001' => 'Post', '1001.00' => 'PostFinance', '2' => 'Passiven', '29' => 'Eigenkapital', '299' => 'Bilanzüberschuss/-fehlbetrag', '2990' => 'Jahresergebnis', '2990.00' => 'Jahresergebnis', '2999' => 'Kumulierte Ergebnisse der Vorjahre', '2999.00' => 'Kumulierte Ergebnisse der Vorjahre'],
    ];

    /** Abschnitt, Institution, Funktion, Dimension, Konto, Vorhaben, Beträge in Franken, Begründung */
    private const LINES = [
        ['er', '1110', '2130', null, '3020.00', null, [500, 450, 440.5], null],
        ['er', '1110', '2130', null, '3104.00', null, [120, 80, 90.25], 'Neue Lehrmittel für drei Klassen'],
        ['er', '1110', '2130', null, '4260.00', null, [15, 20, -3.35], 'Weniger Rückerstattungen; bisher auf Konto 3104.00 geführt und dort gegengerechnet, deshalb über mehrere Zeilen begründet'],
        ['er', '1210', '2130', null, '3020.00', null, [300, null, 310], null],
        ['er', '1800', '2170', null, '3144.00', null, [70, 60, 50], null],
        ['er', '1800', '2170', null, '3300.40', null, [30, 30, 30], null],
        ['er', '9000', '9100', null, '4000.00', null, [1100, 700, 900], null],
        ['er_dim', '1800', null, '1', '3144.00', null, [40, 40, 25], null],
        ['er_dim', '1800', null, '2', '3144.00', null, [30, 20, 25], null],
        ['er_dim', '1800', null, '2', '3300.40', null, [30, 30, 30], null],
        ['ir_vv', '1800', '2170', null, '5040.00', 'INV00101', [2000, 1500, null], 'Zweite Etappe'],
        ['ir_vv', '1210', '2130', null, '5060.00', 'INV00102', [250, null, 125], null],
    ];

    private function statement(StatementKind $kind = StatementKind::Budget): Statement
    {
        $statement = Statement::query()->create([
            'kind' => $kind, 'year' => 2031, 'entity' => 'Schulgemeinde Musterwil', 'original_name' => 'muster.pdf', 'storage_path' => 'x.pdf',
            'sha256' => str_repeat('0', 64), 'size_bytes' => 1, 'page_map' => [], 'closing_institution' => '9090', 'closing_function' => '9999',
        ]);
        $lines = self::LINES;
        if ($kind === StatementKind::Accounts) {
            // Ergebnis 95, Passiven negativ
            array_push($lines, ['balance', null, null, null, '1001.00', null, [1095, 1000, null], null],
                ['balance', null, null, null, '2990.00', null, [-95, -60, null], null], ['balance', null, null, null, '2999.00', null, [-1000, -940, null], null]);
        }
        foreach (self::NAMES as $scheme => $names) {
            foreach ($scheme === 'balance' && $kind === StatementKind::Budget ? [] : $names as $code => $name) {
                StatementCode::query()->create(['statement_id' => $statement->id, 'scheme' => $scheme, 'code' => (string) $code, 'name' => $name]);
            }
        }
        foreach ($lines as [$section, $institution, $function, $dimension, $account, $project, $amounts, $note]) {
            [$current, $compare, $prior] = array_map(fn ($v) => $v === null ? null : (int) round($v * 100), $amounts);
            StatementLine::query()->create([
                'statement_id' => $statement->id, 'section' => $section, 'institution_code' => $institution, 'function_code' => $function,
                'dimension_code' => $dimension, 'account_code' => $account, 'project_code' => $project, 'current_cents' => $current,
                'compare_cents' => $compare, 'prior_cents' => $prior, 'note' => $note,
            ]);
        }

        $inputs = ['population' => [2000, 1950, 1900], 'tax_rate' => [20, 20, 19], 'tax_power' => [3100, 3050, 3000]]
            + ($kind === StatementKind::Budget ? ['financial_assets' => [null, null, 1500], 'debt' => [null, null, 400]] : ['cash_result' => [null, null, 60], 'cash_opening' => [null, null, 940], 'cash_closing' => [null, null, 1000]]);
        foreach ($inputs as $key => $values) {
            [$current, $compare, $prior] = array_map(fn ($v) => $v === null ? null : $v * 100, $values);
            StatementInput::query()->create(['statement_id' => $statement->id, 'key' => $key, 'current_value' => $current, 'compare_value' => $compare, 'prior_value' => $prior]);
        }

        return $statement;
    }

    /** PDF mit erfundenen Zahlen */
    private function pdf(StatementKind $kind = StatementKind::Budget): string
    {
        $statement = $this->statement($kind);
        $pdf = StatementPdf::figures($statement);
        $statement->delete();

        return $pdf;
    }

    private function import(User $user, StatementKind $kind = StatementKind::Budget): Statement
    {
        $this->actingAs($user)->post('/import', ['file' => UploadedFile::fake()->createWithContent('abschluss.pdf', $this->pdf($kind))])
            ->assertSessionHasNoErrors()->assertSessionHas('import');

        return Statement::query()->firstOrFail();
    }

    /** @return list<string> */
    private function values(Statement $statement): array
    {
        return $statement->lines()->get()->map(fn (StatementLine $l) => implode('|', [
            $l->section, $l->institution_code, $l->function_code, $l->dimension_code, $l->account_code, $l->project_code,
            (int) $l->current_cents, (int) $l->compare_cents, (int) $l->prior_cents, $l->note,
        ]))->sort()->values()->all();
    }

    private function line(Statement $statement, string $section, string $account, string $institution = '1800'): StatementLine
    {
        return $statement->lines()->where('section', $section)->where('account_code', $account)->where('institution_code', $institution)->firstOrFail();
    }

    public function test_ausgabe_und_einlesen_ergeben_dieselben_zahlen(): void
    {
        $user = $this->user();
        foreach (StatementKind::cases() as $kind) {
            $source = $this->statement($kind);
            $expected = $this->values($source);
            $source->delete();
            $statement = $this->import($user, $kind);
            $this->assertSame($expected, $this->values($statement));
            $this->assertSame([], $statement->findings);
            $this->assertGreaterThan(50, $statement->checks_passed);
            $this->assertSame([$kind, 2031, 'Schulgemeinde Musterwil', '9090', '9999'], [$statement->kind, $statement->year, $statement->entity, $statement->closing_institution, $statement->closing_function]);
            $this->assertStringContainsString('zwei Zeilen', $statement->codes()->where('code', 'INV00101')->firstOrFail()->name);
            // ganzes Dokument: Titelblatt und Inhalt aus dem Original, Tabellen neu, dieselben Zahlen
            $again = app(StatementService::class)->import($this->temporary(StatementPdf::full($statement)), 'neu.pdf', true);
            $this->assertSame($expected, $this->values($again));
            $again->delete();
        }
    }

    public function test_ergebnis_wird_gerechnet(): void
    {
        $this->user();
        $report = new StatementReport($this->statement());
        $this->assertSame([9500, 10000, -2410], $report->totals()['result']);
        $rows = collect($report->table('er_institution')['rows'])->where('type', 'closing')->keyBy('code');
        $this->assertSame([9500, null, 10000, null, null, null], $rows['9000.00']['cells']);
        $this->assertSame([null, null, null, null, null, 2410], $rows['9001.00']['cells']);
        $total = collect($report->table('er_institution')['rows'])->last();
        $this->assertSame([111500, 111500, 72000, 72000, 92075, 92075], $total['cells']);
        $grade = collect($report->table('financing')['rows'])->last();
        $this->assertSame('5.56 %', $grade['cells'][0]);   // (95 + 30) / 2250
    }

    public function test_bearbeiten_rechnet_totale_neu(): void
    {
        $statement = $this->import($this->user());
        $line = $this->line($statement, 'er', '3104.00', '1110');
        $this->patch("/schulgemeinde/zeilen/{$line->id}", ['current' => "1'120.00", 'compare' => '80', 'prior' => '90.25', 'note' => 'Neu', 'lock_version' => $line->lock_version])
            ->assertSessionHas('success');
        $statement->refresh();
        $this->assertNotNull($statement->edited_at);
        $this->assertSame(-90500, (new StatementReport($statement))->totals()['result'][0]);
        // veralteter Stand
        $this->patch("/schulgemeinde/zeilen/{$line->id}", ['current' => '1', 'lock_version' => $line->lock_version])->assertSessionHas('error');
        $this->patch("/schulgemeinde/zeilen/{$line->id}", ['current' => 'abc'])->assertSessionHasErrors('current');

        $this->get("/schulgemeinde/{$statement->id}?ansicht=er_function")->assertInertia(fn (Assert $p) => $p->component('statements/show')
            ->where('table.key', 'er_function')->where('totals.result.0', -90500)->has('checks', 0));
        $response = $this->get("/schulgemeinde/{$statement->id}/export")->assertOk();
        $this->assertStringContainsString('Budget-2031-Tabellen-Entwurf.pdf', (string) $response->headers->get('content-disposition'));
        $this->assertStringStartsWith('%PDF-', (string) $response->getContent());
        $this->get("/schulgemeinde/{$statement->id}/export?umfang=vollstaendig")->assertOk();
        $this->get("/schulgemeinde/{$statement->id}/original/export")->assertOk();
    }

    public function test_dimension_zieht_die_institution_nach(): void
    {
        $statement = $this->import($this->user());
        $line = $this->line($statement, 'er_dim', '3300.40');
        $this->patch("/schulgemeinde/zeilen/{$line->id}", ['current' => '50', 'compare' => '30', 'prior' => '30'])->assertSessionHas('success');
        $main = $this->line($statement, 'er', '3300.40');
        $this->assertSame([5000, 3000, 3000], $main->cents());
        // direkte Änderung der Institution: Unterschied wird gemeldet
        $this->patch("/schulgemeinde/zeilen/{$main->id}", ['current' => '60', 'compare' => '30', 'prior' => '30'])->assertSessionHas('success');
        $this->get("/schulgemeinde/{$statement->id}")->assertInertia(fn (Assert $p) => $p->has('checks', 1)->where('checks.0.difference_cents', 1000));
    }

    public function test_zeilen_hinzufuegen_und_loeschen(): void
    {
        $statement = $this->import($this->user());
        $url = "/schulgemeinde/{$statement->id}/zeilen";
        $this->post($url, ['account_code' => '3113.00', 'institution_code' => '1210', 'current' => '10'])->assertSessionHas('error');   // Bezeichnung fehlt
        $this->post($url, ['account_code' => '3113.00', 'account_name' => 'Hardware', 'institution_code' => '1210', 'current' => '10'])->assertSessionHas('success');
        $this->assertSame('2130', $this->line($statement, 'er', '3113.00', '1210')->function_code);
        $this->post($url, ['account_code' => '3113.00', 'institution_code' => '1210', 'current' => '10'])->assertSessionHas('error');   // besteht schon
        $this->post($url, ['account_code' => '9000.00', 'institution_code' => '1210'])->assertSessionHasErrors('account_code');
        $this->post($url, ['account_code' => '1001.00', 'account_name' => 'Post', 'current' => '10'])->assertSessionHas('error');   // Budget ohne Bilanz
        $this->post($url, ['account_code' => '5060.00', 'institution_code' => '1800', 'project_code' => 'INV00300', 'project_name' => 'Ahorn, Mobiliar', 'current' => '99'])->assertSessionHas('success');

        // neue Zeile in einer Dimension erhöht die Institution
        $this->post($url, ['account_code' => '3300.40', 'institution_code' => '1800', 'dimension_code' => '1', 'current' => '5'])->assertSessionHas('success');
        $this->assertSame(3500, $this->line($statement, 'er', '3300.40')->current_cents);
        $added = $statement->lines()->where('section', 'er_dim')->where('dimension_code', '1')->where('account_code', '3300.40')->firstOrFail();
        $this->delete("/schulgemeinde/zeilen/{$added->id}")->assertSessionHas('success');
        $this->assertSame(3000, $this->line($statement, 'er', '3300.40')->current_cents);
        $this->assertSame([0, 0], array_column((new StatementReport($statement))->checks(), 'difference_cents') + [1 => 0]);
    }

    public function test_ersetzen_und_loeschen_entfernt_die_datei(): void
    {
        $user = $this->user();
        $pdf = $this->pdf();
        $upload = fn (array $data = []) => $this->actingAs($user)->post('/import', $data + ['file' => UploadedFile::fake()->createWithContent('b.pdf', $pdf)]);
        $upload()->assertSessionHas('import');
        $upload()->assertSessionHasErrors('file');
        $upload(['replace' => true])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('statements', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles('finance/abschluesse'));
        $statement = Statement::query()->firstOrFail();
        $this->delete("/schulgemeinde/{$statement->id}")->assertRedirect('/');
        $this->assertDatabaseCount('statement_lines', 0);
        $this->assertCount(0, Storage::disk('local')->allFiles('finance/abschluesse'));
    }

    public function test_fremde_pdf_werden_abgelehnt(): void
    {
        $this->actingAs($this->user());
        $this->post('/import', ['file' => UploadedFile::fake()->createWithContent('a.pdf', 'kein PDF')])->assertSessionHasErrors('file');
        $this->post('/import', ['file' => UploadedFile::fake()->createWithContent('a.pdf', "%PDF-1.4\nkaputt")])->assertSessionHasErrors('file');
        $other = new \FPDF;
        $other->AddPage();
        $other->SetFont('Helvetica', '', 12);
        $other->Cell(100, 10, 'Einladung zum Sommerfest');
        $this->post('/import', ['file' => UploadedFile::fake()->createWithContent('a.pdf', (string) $other->Output('S'))])->assertSessionHasErrors('file');
        $this->assertDatabaseCount('statements', 0);
    }

    public function test_rechte_und_mandant(): void
    {
        $admin = $this->user();
        $statement = $this->import($admin);
        $line = $this->line($statement, 'er', '3104.00', '1110');
        $reader = $this->user('reader', $this->organization);
        $this->actingAs($reader)->get("/schulgemeinde/{$statement->id}")->assertOk();
        $this->patch("/schulgemeinde/zeilen/{$line->id}", ['current' => '1'])->assertForbidden();
        $editor = $this->user('editor', $this->organization);
        $this->actingAs($editor)->delete("/schulgemeinde/{$statement->id}")->assertForbidden();

        $other = $this->user('admin', Organization::query()->create(['name' => 'Andere Schule']));
        Tenant::set(null);
        $this->actingAs($other)->get("/schulgemeinde/{$statement->id}")->assertNotFound();
        $this->get("/schulgemeinde/{$statement->id}/export")->assertNotFound();
        $this->patch("/schulgemeinde/zeilen/{$line->id}", ['current' => '1'])->assertNotFound();
    }

    public function test_tabellen_nach_formularsatz_werden_gerechnet(): void
    {
        $budget = $this->import($this->user());
        $this->assertSame([], $budget->findings);
        $cells = fn (Statement $statement, string $view) => array_column((new StatementReport($statement))->table($view)['rows'], 'cells', 'name');

        $taxes = $cells($budget, 'taxes');
        $this->assertSame([102000, 62000], $taxes['Gesamtaufwand']);
        $this->assertSame([-100500, -60000], $taxes['Zu deckender Aufwandüberschuss (-)']);
        $this->assertSame([110000, 70000], $taxes['Steuerertrag Rechnungsjahr']);
        $this->assertSame([3000, 3000, 3000], $cells($budget, 'depreciation')['Total']);
        $equilibrium = $cells($budget, 'balanced_budget');
        $this->assertSame([110000], $equilibrium['Nettovermögen (+) / Nettoschuld (-) per 31.12.2029']);
        $this->assertSame([6300], $equilibrium['Zulässiger Aufwandüberschuss bei einer Nettoschuld (§ 92 Abs. 2 GG)']);   // 30 + 3 % von 1100
        $figures = array_values($cells($budget, 'key_figures'));
        $this->assertSame(["2'000", "1'950", "1'900"], $figures[0]);
        $this->assertSame([null, null, '-122.22 %'], $figures[5]);

        // Angabe ändern: Kennzahl rechnet nach, Spalten ohne Wert bleiben leer
        $url = "/schulgemeinde/{$budget->id}";
        $this->patch("{$url}/angaben/debt", ['current' => '7', 'prior' => '2400'])->assertSessionHas('success');
        $this->assertSame([null, null, 240000], $budget->inputs()->where('key', 'debt')->firstOrFail()->values());
        $this->assertSame([-90000], $cells($budget, 'balanced_budget')['Nettovermögen (+) / Nettoschuld (-) per 31.12.2029']);
        $this->assertNotNull($budget->refresh()->edited_at);
        $this->patch("{$url}/angaben/cash_opening", ['prior' => '1'])->assertSessionHas('error');   // nur in der Jahresrechnung
        $this->get("{$url}?ansicht=balanced_budget")->assertInertia(fn (Assert $p) => $p->where('inputs.debt.cents.2', 240000)->where('inputs.debt.columns', [2]));
        $this->actingAs($this->user('reader', $this->organization))->patch("{$url}/angaben/debt", ['prior' => '1'])->assertForbidden();
    }

    public function test_grafiken(): void
    {
        $budget = $this->import($this->user());
        $this->get("/schulgemeinde/{$budget->id}?ansicht=grafiken")->assertInertia(fn (Assert $p) => $p->where('table', null)
            ->where('charts.years.0.expense_cents', 102000)->has('charts.years', 3)->etc());
        $charts = (new StatementReport($budget))->charts();
        $totals = (new StatementReport($budget))->totals();
        $internal = (new StatementReport($budget))->groupSum('er', ['39'])[0];
        $this->assertSame($totals['expense'][0], array_sum(array_column($charts['expense'], 'current_cents')) + $internal);
        $this->assertNotSame([], $charts['functions']);
        $this->get("/schulgemeinde/{$budget->id}")->assertInertia(fn (Assert $p) => $p->where('charts', null)->has('table.rows'));
    }

    public function test_geldfluss_und_eigenkapital(): void
    {
        $accounts = $this->import($this->user(), StatementKind::Accounts);
        $this->assertSame([], $accounts->findings);
        $report = new StatementReport($accounts);
        $cash = array_column($report->table('cash_flow')['rows'], 'cells', 'name');
        $this->assertSame([12500, 6000], $cash['Geldfluss aus betrieblicher Tätigkeit (Cashflow)']);
        $this->assertSame([-225000, null], $cash['Saldo der Investitionsrechnung (Nettoinvestitionen)']);
        $this->assertSame([9500, 6000], $cash['Zunahme (+) / Abnahme (-) Flüssige Mittel und kurzfristige Geldanlagen']);
        $equity = array_column($report->table('equity')['rows'], 'cells', 'code');
        $this->assertSame([6000, -6000, 0, 0, 9500, 9500], $equity['2990']);
        $this->assertSame([94000, 6000, 0, 0, 0, 100000], $equity['2999']);
        // Die erfundene Bilanz führt die Investitionen nicht: Der Geldfluss geht nicht auf und wird gemeldet
        $open = array_filter(array_column($report->checks(), 'difference_cents', 'label'));
        $this->assertSame(['Geldflussrechnung und Veränderung der flüssigen Mittel' => 12500 - 225000 - 9500], $open);
    }

    public function test_excel_mit_formeln_nach_den_vorlagen(): void
    {
        foreach ([[StatementKind::Budget, ['STE', 'FI_1', 'HHGG', 'ER', 'IR_VV', 'A1', 'A2']], [StatementKind::Accounts, ['ER', 'BI', 'GFR', 'A11', 'BI_1', 'A13', 'A14']]] as [$kind, $expected]) {
            $statement = $this->import($this->user(), $kind);
            $this->get("/schulgemeinde/{$statement->id}/excel/export")->assertOk()
                ->assertHeader('content-disposition', 'attachment; filename="'.str_replace(' ', '-', $statement->title()).'.xlsx"');
            $sheets = $this->sheets(StatementWorkbook::build($statement));
            $this->assertSame([], array_diff($expected, array_keys($sheets)));
            $formulas = 0;
            foreach ($sheets as $name => $cells) {
                foreach ($cells as $address => [$value, $formula]) {
                    if ($formula !== null) {
                        $formulas++;
                        $this->assertEqualsWithDelta((float) $value, $this->evaluate($formula, $cells), 0.001, "{$name}!{$address} = {$formula}");
                    }
                }
            }
            $this->assertGreaterThan(40, $formulas);
            $statement->delete();
        }
    }

    /** @return array<string, array<string, array{string, string|null}>> Blatt → Zelle → Wert und Formel */
    private function sheets(string $content): array
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($this->temporary($content)));
        $book = simplexml_load_string((string) $zip->getFromName('xl/workbook.xml'));
        $this->assertNotFalse($book);
        $out = [];
        foreach ($book->sheets->sheet as $sheet) {
            $xml = simplexml_load_string((string) $zip->getFromName('xl/worksheets/sheet'.(count($out) + 1).'.xml'));
            $this->assertNotFalse($xml);
            $cells = [];
            foreach ($xml->sheetData->row as $row) {
                foreach ($row->c as $cell) {
                    $cells[(string) $cell['r']] = [isset($cell->v) ? (string) $cell->v : (string) $cell->is->t, isset($cell->f) ? (string) $cell->f : null];
                }
            }
            $out[(string) $sheet['name']] = $cells;
        }

        return $out;
    }

    /** @param  array<string, array{string, string|null}>  $cells */
    private function evaluate(string $formula, array $cells): float
    {
        if (preg_match('/^SUM\(([A-Z]+)(\d+):[A-Z]+(\d+)\)$/', $formula, $m) === 1) {
            return array_sum(array_map(fn (int $r) => (float) ($cells[$m[1].$r][0] ?? 0), range((int) $m[2], (int) $m[3])));
        }
        preg_match_all('/([+-]?)([A-Z]+\d+)/', $formula, $parts, PREG_SET_ORDER);
        $this->assertSame($formula, implode('', array_column($parts, 0)));

        return array_sum(array_map(fn (array $p) => ($p[1] === '-' ? -1 : 1) * (float) ($cells[$p[2]][0] ?? 0), $parts));
    }

    private function temporary(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'abschluss');
        file_put_contents($path, $content);
        $this->beforeApplicationDestroyed(fn () => @unlink($path));

        return $path;
    }
}
