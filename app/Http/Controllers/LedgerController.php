<?php

namespace App\Http\Controllers;

use App\Finance\Excel\LedgerExporter;
use App\Finance\LedgerService;
use App\Models\Account;
use App\Models\CostCenter;
use App\Models\Ledger;
use App\Models\LedgerAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class LedgerController extends Controller
{
    public function show(Ledger $ledger, LedgerService $service): Response
    {
        return Inertia::render('ledgers/show', [
            'ledger' => $ledger->only(['id', 'year', 'title']),
            'summary' => $service->summary($ledger),
            'accounts' => LedgerAccount::query()->where('ledger_id', $ledger->id)->with(['costCenter', 'account'])->get()
                ->sortBy(fn (LedgerAccount $a) => sprintf('%05d %s', $a->costCenter->sort_order, $a->account->code))
                ->map(fn (LedgerAccount $a) => ['id' => $a->id, 'number' => $a->number(), 'name' => $a->overview_label ?? $a->account->name, 'cost_center' => $a->costCenter->short_name])
                ->values(),
            'template' => $ledger->template?->only(['original_name', 'findings', 'created_at']),
            'has_budget' => $service->budgetTotals($ledger->year) !== [],
            'cost_centers' => CostCenter::query()->orderBy('sort_order')->orderBy('code')->get(['id', 'code', 'name']),
            'known_accounts' => Account::query()->orderBy('code')->get(['code', 'name']),
            'next_year_exists' => Ledger::query()->where('year', $ledger->year + 1)->exists(),
        ]);
    }

    public function storeAccount(Request $request, Ledger $ledger, LedgerService $service): RedirectResponse
    {
        $data = $request->validate([
            'cost_center_id' => ['required', 'uuid', Rule::in(CostCenter::query()->pluck('id')->all())],
            'code' => ['required', 'string', 'regex:/^\d{4}\.\d{2}$/'],
            'name' => ['nullable', 'string', 'max:200'],
            'budget' => ['nullable', 'string', 'max:30'],
        ], ['code.regex' => 'Bitte das Sachkonto in der Form 3104.00 angeben.']);
        $budget = $this->amount($data['budget'] ?? null, 'budget');
        $center = CostCenter::query()->whereKey($data['cost_center_id'])->firstOrFail();

        return $this->attempt(fn () => $service->createAccount($ledger, $center, $data['code'], $data['name'] ?? null, $budget), "Konto {$center->code}.{$data['code']} angelegt.");
    }

    /** Vorschau: welche Formeln der Export mit «Formeln reparieren» ersetzt */
    public function repairs(Ledger $ledger): Response|RedirectResponse
    {
        try {
            $exporter = new LedgerExporter;
            $file = $exporter->export($ledger, true);
            @unlink($file['path']);
        } catch (RuntimeException $e) {
            return redirect()->route('ledgers.show', $ledger)->with('error', $e->getMessage());
        }

        return Inertia::render('ledgers/repairs', ['ledger' => $ledger->only(['id', 'year', 'title']), 'repairs' => $exporter->repairs]);
    }

    public function export(Request $request, Ledger $ledger): BinaryFileResponse|RedirectResponse
    {
        try {
            $file = (new LedgerExporter)->export($ledger, $request->boolean('reparieren'));
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return response()->download($file['path'], $file['filename'], [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public function rollover(Request $request, Ledger $ledger, LedgerService $service): RedirectResponse
    {
        $year = (int) $request->validate(['year' => ['required', 'integer', 'between:2000,2100']])['year'];
        try {
            $new = $service->rollover($ledger, $year);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('ledgers.show', $new)->with('success', "Rechnungskontrolle {$year} angelegt.");
    }

    public function applyBudget(Ledger $ledger, LedgerService $service): RedirectResponse
    {
        try {
            $count = $service->applyBudget($ledger);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Budget {$ledger->year} übernommen ({$count} Konten geändert).");
    }
}
