<?php

namespace App\Http\Controllers;

use App\Enums\TemplateType;
use App\Finance\ImportService;
use App\Models\WorkbookTemplate;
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
        return Inertia::render('import', [
            'templates' => WorkbookTemplate::query()->latest('created_at')->limit(20)
                ->get(['id', 'template_type', 'original_name', 'size_bytes', 'created_at'])
                ->map(fn (WorkbookTemplate $t) => ['id' => $t->id, 'type' => $t->template_type->label(), 'name' => $t->original_name, 'size' => $t->size_bytes, 'imported_at' => $t->created_at?->toIso8601String()]),
            'max_kb' => (int) config('finance.max_upload_kb'),
        ]);
    }

    public function store(Request $request, ImportService $service): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'extensions:xlsx', 'max:'.(int) config('finance.max_upload_kb')],
            'replace' => ['boolean'],
        ]);
        $file = $request->file('file');
        abort_unless($file instanceof UploadedFile, 422);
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
}
