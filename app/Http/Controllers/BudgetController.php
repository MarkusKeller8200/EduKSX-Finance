<?php

namespace App\Http\Controllers;

use App\Finance\BudgetService;
use App\Finance\Excel\BudgetExporter;
use App\Models\Account;
use App\Models\Budget;
use App\Models\BudgetPosition;
use App\Models\BudgetPositionAmount;
use App\Models\CostCenter;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class BudgetController extends Controller
{
    public function show(Budget $budget, BudgetService $service): Response
    {
        return Inertia::render('budgets/show', [
            'budget' => $this->summary($budget),
            'overview' => $service->overview($budget),
            'template' => $budget->template?->only(['original_name', 'findings', 'created_at']),
        ]);
    }

    public function account(Budget $budget, Account $account): Response
    {
        $positions = BudgetPosition::query()->where('budget_id', $budget->id)->where('account_id', $account->id)
            ->with(['amounts.values'])->orderBy('position')->get();

        return Inertia::render('budgets/account', [
            'budget' => $this->summary($budget),
            'account' => $account->only(['id', 'code', 'name']),
            'cost_centers' => CostCenter::query()->orderBy('sort_order')->get(['id', 'code', 'name', 'short_name']),
            'positions' => $positions->map(fn (BudgetPosition $p) => [
                'id' => $p->id,
                'position' => $p->position,
                'label' => $p->label,
                'remark' => $p->remark,
                'detail' => $p->detail,
                'quantity' => Money::unscale($p->quantity_milli, 1000),
                'unit_cost_cents' => $p->unit_cost_cents,
                'factor' => Money::unscale($p->factor_ppm, 1_000_000),
                'annual_cents' => $p->annualCents(),
                'calculated' => $p->calculated_fields ?? [],
                'lock_version' => $p->lock_version,
                'amounts' => $p->amounts->mapWithKeys(fn (BudgetPositionAmount $a) => [$a->cost_center_id => [
                    'id' => $a->id,
                    'amount_cents' => $a->amount_cents,
                    'share' => Money::unscale($a->share_ppm, 1_000_000),
                    'allocated_cents' => $p->annualCents() !== null && $a->share_ppm !== null ? (int) round($p->annualCents() * $a->share_ppm / 1_000_000) : null,
                    'calculated' => $a->calculated_fields ?? [],
                    'lock_version' => $a->lock_version,
                    'values' => $a->values->sortByDesc('year')->map(fn ($v) => ['year' => $v->year, 'type' => $v->value_type->value, 'amount_cents' => $v->amount_cents])->values(),
                ]]),
            ]),
        ]);
    }

    public function updatePosition(Request $request, BudgetPosition $position, BudgetService $service): RedirectResponse
    {
        $data = $request->validate([
            'label' => ['sometimes', 'nullable', 'string', 'max:300'],
            'remark' => ['sometimes', 'nullable', 'string', 'max:500'],
            'detail' => ['sometimes', 'nullable', 'string', 'max:300'],
            'quantity' => ['sometimes', 'nullable', 'numeric', 'between:-1000000,1000000'],
            'unit_cost' => ['sometimes', 'nullable', 'string', 'max:30'],
            'factor' => ['sometimes', 'nullable', 'numeric', 'between:-1000,1000'],
            'lock_version' => ['nullable', 'integer'],
        ]);
        $values = array_intersect_key($data, array_flip(['label', 'remark', 'detail']));
        if (array_key_exists('quantity', $data)) {
            $values['quantity_milli'] = Money::scaled($data['quantity'], 1000);
        }
        if (array_key_exists('unit_cost', $data)) {
            $values['unit_cost_cents'] = $this->cents($data['unit_cost']);
        }
        if (array_key_exists('factor', $data)) {
            $values['factor_ppm'] = Money::scaled($data['factor'], 1_000_000);
        }

        return $this->attempt(fn () => $service->updatePosition($position, $values, $data['lock_version'] ?? null), 'Position gespeichert.');
    }

    public function updateAmount(Request $request, BudgetPositionAmount $amount, BudgetService $service): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['sometimes', 'nullable', 'string', 'max:30'],
            'share' => ['sometimes', 'nullable', 'numeric', 'between:-10,10'],
            'lock_version' => ['nullable', 'integer'],
        ]);
        $values = [];
        if (array_key_exists('amount', $data)) {
            $values['amount_cents'] = $this->cents($data['amount']);
        }
        if (array_key_exists('share', $data)) {
            $values['share_ppm'] = Money::scaled($data['share'], 1_000_000);
        }

        return $this->attempt(fn () => $service->updateAmount($amount, $values, $data['lock_version'] ?? null), 'Betrag gespeichert.');
    }

    public function storePosition(Request $request, Budget $budget, Account $account, BudgetService $service): RedirectResponse
    {
        $data = $request->validate(['label' => ['required', 'string', 'max:300']]);

        return $this->attempt(fn () => $service->addPosition($budget, $account, $data), 'Position hinzugefügt.');
    }

    /** Begründung einer Abweichung gegenüber dem Vorjahresbudget */
    public function reason(Request $request, Budget $budget, Account $account, BudgetService $service): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:1000']]);

        return $this->attempt(fn () => $service->setReason($budget, $account, $data['reason'] ?? null), 'Begründung gespeichert.');
    }

    public function submit(Request $request, Budget $budget, BudgetService $service): RedirectResponse
    {
        return $this->attempt(fn () => $service->submit($budget, $request->input('lock_version')), "Budget {$budget->year} eingereicht. Die Beträge sind jetzt gesperrt.");
    }

    public function withdraw(Request $request, Budget $budget, BudgetService $service): RedirectResponse
    {
        return $this->attempt(fn () => $service->withdraw($budget, $request->input('lock_version')), "Budget {$budget->year} ist wieder im Entwurf.");
    }

    public function approve(Request $request, Budget $budget, BudgetService $service): RedirectResponse
    {
        $data = $request->validate([
            'decided_on' => ['required', 'date_format:Y-m-d'],
            'decided_by' => ['required', 'string', 'max:120'],
            'decision_ref' => ['nullable', 'string', 'max:120'],
            'lock_version' => ['nullable', 'integer'],
        ]);

        return $this->attempt(
            fn () => $service->approve($budget, $data['decided_on'], $data['decided_by'], $data['decision_ref'] ?? null, $data['lock_version'] ?? null),
            "Beschluss zum Budget {$budget->year} erfasst.",
        );
    }

    public function revoke(Request $request, Budget $budget, BudgetService $service): RedirectResponse
    {
        return $this->attempt(fn () => $service->revokeApproval($budget, $request->input('lock_version')), "Beschluss zum Budget {$budget->year} zurückgenommen.");
    }

    public function export(Budget $budget): BinaryFileResponse|RedirectResponse
    {
        try {
            $file = (new BudgetExporter)->export($budget);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return response()->download($file['path'], $file['filename'], [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    /** @return array<string, mixed> */
    private function summary(Budget $budget): array
    {
        return $budget->only(['id', 'year', 'title', 'decided_by', 'decision_ref', 'lock_version']) + [
            'status' => $budget->status->value,
            'status_label' => $budget->status->label(),
            'decided_on' => $budget->decided_on?->toDateString(),
        ];
    }

    private function cents(?string $value): ?int
    {
        try {
            return Money::cents($value);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }
    }
}
