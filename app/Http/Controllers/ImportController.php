<?php

namespace App\Http\Controllers;

use App\Enums\TemplateType;
use App\Finance\ImportService;
use App\Models\Statement;
use App\Models\WorkbookTemplate;
use App\Statements\StatementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;

final class ImportController extends Controller
{
    public function create(): Response
    {
        $templates = WorkbookTemplate::query()->latest('created_at')->limit(20)
            ->get(['id', 'template_type', 'original_name', 'created_at'])
            ->map(fn (WorkbookTemplate $t) => ['id' => $t->id, 'type' => $t->template_type->label(), 'name' => $t->original_name, 'imported_at' => $t->created_at?->toIso8601String()]);
        $statements = Statement::query()->latest('created_at')->limit(20)
            ->get(['id', 'kind', 'year', 'original_name', 'created_at'])
            ->map(fn (Statement $s) => ['id' => $s->id, 'type' => $s->title().' der Schulgemeinde', 'name' => $s->original_name, 'imported_at' => $s->created_at?->toIso8601String()]);

        return Inertia::render('import', [
            'templates' => $templates->toBase()->merge($statements)->sortByDesc('imported_at')->values(),
            'max_kb' => (int) config('finance.max_upload_kb'),
        ]);
    }

    public function store(Request $request, ImportService $service, StatementService $statements): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx,pdf', 'max:'.(int) config('finance.max_upload_kb')],
            'replace' => ['boolean'],
        ]);
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);
        if (strtolower($file->getClientOriginalExtension()) === 'pdf') {
            return $this->storeStatement($file, $statements, $request->boolean('replace'));
        }
        try {
            $result = $service->import($file->getRealPath(), $file->getClientOriginalName(), $request->boolean('replace'));
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }
        $route = $result['type'] === TemplateType::Ledger ? route('ledgers.show', $result['id']) : route('budgets.show', $result['id']);

        return back()->with('import', [
            'type' => $result['type']->label(),
            'year' => $result['year'],
            'url' => $route,
            'counts' => $result['counts'],
            'findings' => $result['findings'],
        ]);
    }

    /** Budget oder Jahresrechnung der ganzen Schulgemeinde als PDF */
    private function storeStatement(UploadedFile $file, StatementService $service, bool $replace): RedirectResponse
    {
        if (file_get_contents($file->getRealPath(), length: 5) !== '%PDF-') {
            return back()->withErrors(['file' => 'Die Datei ist kein PDF.']);
        }
        try {
            $statement = $service->import($file->getRealPath(), $file->getClientOriginalName(), $replace);
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        }
        $codes = $statement->codes()->get(['scheme'])->countBy('scheme');

        return back()->with('import', [
            'type' => $statement->kind->label(),
            'year' => $statement->year,
            'url' => route('statements.show', $statement),
            'counts' => [
                'Zeilen' => $statement->lines()->count(), 'Institutionen' => $codes['institution'] ?? 0,
                'Funktionen' => $codes['function'] ?? 0, 'Vorhaben' => $codes['project'] ?? 0, 'Totale stimmen überein' => $statement->checks_passed,
            ],
            'findings' => $statement->findings ?? [],
        ]);
    }
}
