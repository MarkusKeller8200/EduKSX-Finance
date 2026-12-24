<?php

namespace App\Http\Controllers;

use App\Models\Statement;
use App\Models\StatementInput;
use App\Models\StatementLine;
use App\Statements\StatementAnnex;
use App\Statements\StatementPdf;
use App\Statements\StatementReport;
use App\Statements\StatementService;
use App\Statements\StatementWorkbook;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Budget und Jahresrechnung der ganzen Schulgemeinde: ansehen, bearbeiten, als PDF oder Excel ausgeben */
final class StatementController extends Controller
{
    public function __construct(private readonly StatementService $service) {}

    public function show(Request $request, Statement $statement): Response
    {
        $report = new StatementReport($statement);
        $views = $report->available();
        $view = $request->string('ansicht')->toString();
        $charts = $view === 'grafiken';
        if (! $charts && ! isset($views[$view])) {
            $view = isset($views['er_institution']) ? 'er_institution' : (string) array_key_first($views);
        }
        $table = $charts || $view === '' ? null : $report->table($view);
        $ids = array_filter(array_column($table['rows'] ?? [], 'line'));
        $codes = $statement->codes()->whereIn('scheme', ['institution', 'dimension'])->orderBy('code')->get(['scheme', 'code', 'name']);

        return Inertia::render('statements/show', [
            'statement' => [
                'id' => $statement->id, 'title' => $statement->title(), 'entity' => $statement->entity, 'kind' => $statement->kind->value,
                'original_name' => $statement->original_name, 'imported_at' => $statement->created_at?->toIso8601String(),
                'edited_at' => $statement->edited_at?->toIso8601String(), 'findings' => $statement->findings ?? [],
                'checks_passed' => $statement->checks_passed, 'lock_version' => $statement->lock_version,
            ],
            'columns' => $statement->kind->columns($statement->year),
            'views' => ['grafiken' => 'Grafiken'] + $views,
            'charts' => $charts ? $report->charts() : null,
            'table' => $table,
            'lines' => StatementLine::query()->where('statement_id', $statement->id)->whereIn('id', $ids)->get()->mapWithKeys(fn (StatementLine $l) => [$l->id => [
                'section' => $l->section, 'cents' => $l->cents(), 'note' => $l->note, 'lock_version' => $l->lock_version,
            ]]),
            'inputs' => $this->inputs($statement, array_values(array_unique(array_column($table['rows'] ?? [], 'input')))),
            'totals' => $report->totals(),
            'checks' => array_values(array_filter($report->checks(), fn (array $c) => $c['difference_cents'] !== 0)),
            'institutions' => $codes->where('scheme', 'institution')->filter(fn ($c) => strlen($c->code) === 4 && $c->code !== $statement->closing_institution)
                ->map(fn ($c) => ['code' => $c->code, 'name' => $c->name])->values(),
            'dimensions' => $codes->where('scheme', 'dimension')->map(fn ($c) => ['code' => $c->code, 'name' => $c->name])->values(),
            'has_balance' => $report->hasBalance(),
        ]);
    }

    public function storeLine(Request $request, Statement $statement): RedirectResponse
    {
        $data = $request->validate([
            'account_code' => ['required', 'regex:/^[1-8]\d{3}\.\d{2}$/', 'not_regex:/^(59|69)/'],
            'account_name' => ['nullable', 'string', 'max:300'],
            'institution_code' => ['nullable', 'string', 'max:4'],
            'dimension_code' => ['nullable', 'string', 'max:20'],
            'project_code' => ['nullable', 'regex:/^[A-Z]{2,5}\d{3,}$/', 'max:20'],
            'project_name' => ['nullable', 'string', 'max:300'],
        ], [
            'account_code.regex' => 'Die Kontonummer hat die Form 3104.00.',
            'account_code.not_regex' => 'Abschlusskonten rechnet das Modul selbst.',
            'project_code.regex' => 'Die Nummer des Vorhabens hat die Form INV00123.',
        ]);
        /** @var array{account_code: string, account_name?: string|null, institution_code?: string|null, dimension_code?: string|null, project_code?: string|null, project_name?: string|null} $data */
        $line = $data + $this->amounts($request);

        return $this->attempt(fn () => $this->service->addLine($statement, $line), 'Zeile hinzugefügt.');
    }

    public function updateLine(Request $request, StatementLine $line): RedirectResponse
    {
        $data = $this->amounts($request);
        $version = $request->validate(['lock_version' => ['nullable', 'integer']])['lock_version'] ?? null;

        return $this->attempt(fn () => $this->service->updateLine($line, $data, $version), 'Zeile gespeichert.');
    }

    public function updateInput(Request $request, Statement $statement, string $key): RedirectResponse
    {
        ['current_cents' => $current, 'compare_cents' => $compare, 'prior_cents' => $prior] = $this->amounts($request);
        $version = $request->validate(['lock_version' => ['nullable', 'integer']])['lock_version'] ?? null;

        return $this->attempt(fn () => $this->service->updateInput($statement, $key, [$current, $compare, $prior], $version), 'Angabe gespeichert.');
    }

    public function destroyLine(Request $request, StatementLine $line): RedirectResponse
    {
        return $this->attempt(fn () => $this->service->deleteLine($line, $request->input('lock_version')), 'Zeile gelöscht.');
    }

    public function destroy(Request $request, Statement $statement): RedirectResponse
    {
        $title = $statement->title();
        $this->service->delete($statement, $request->input('lock_version'));

        return redirect('/')->with('success', "{$title} gelöscht.");
    }

    public function export(Request $request, Statement $statement): HttpResponse|RedirectResponse
    {
        $full = $request->string('umfang')->toString() === 'vollstaendig';
        try {
            $content = $full ? StatementPdf::full($statement) : StatementPdf::figures($statement);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        $name = str_replace(' ', '-', $statement->title()).($full ? '' : '-Tabellen').($statement->edited_at === null ? '' : '-Entwurf').'.pdf';

        return response($content, 200, [
            'Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function excel(Statement $statement): HttpResponse
    {
        $name = str_replace(' ', '-', $statement->title()).($statement->edited_at === null ? '' : '-Entwurf').'.xlsx';

        return response(StatementWorkbook::build($statement), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => 'attachment; filename="'.$name.'"',
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Eingelesenes PDF, unverändert */
    public function original(Statement $statement): StreamedResponse
    {
        $disk = Storage::disk((string) config('finance.disk'));
        abort_unless($disk->exists($statement->storage_path), 404);

        return $disk->download($statement->storage_path, $statement->original_name, [
            'Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Angaben der gezeigten Tabelle zum Bearbeiten.
     *
     * @param  list<string>  $keys
     * @return array<string, array{name: string, columns: list<int>, cents: array{int|null, int|null, int|null}, lock_version: int|null}>
     */
    private function inputs(Statement $statement, array $keys): array
    {
        $stored = $keys === [] ? collect() : $statement->inputs()->whereIn('key', $keys)->get()->keyBy('key');

        $out = [];
        foreach (array_intersect_key(StatementAnnex::inputs($statement->kind), array_flip($keys)) as $key => $definition) {
            $input = $stored->get($key);
            $out[$key] = $definition + ['cents' => $input instanceof StatementInput ? $input->values() : [null, null, null], 'lock_version' => $input?->lock_version];
        }

        return $out;
    }

    /** @return array{current_cents: int|null, compare_cents: int|null, prior_cents: int|null, note?: string|null} */
    private function amounts(Request $request): array
    {
        $data = $request->validate([
            'current' => ['nullable', 'string', 'max:30'],
            'compare' => ['nullable', 'string', 'max:30'],
            'prior' => ['nullable', 'string', 'max:30'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);
        $amounts = [
            'current_cents' => $this->amount($data['current'] ?? null, 'current'),
            'compare_cents' => $this->amount($data['compare'] ?? null, 'compare'),
            'prior_cents' => $this->amount($data['prior'] ?? null, 'prior'),
        ];

        return array_key_exists('note', $data) ? $amounts + ['note' => $data['note']] : $amounts;
    }
}
