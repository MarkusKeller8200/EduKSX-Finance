<?php

namespace App\Http\Controllers\Api;

use App\Finance\CreditService;
use App\Http\Controllers\Controller;
use App\Models\CommitmentCredit;
use Illuminate\Http\JsonResponse;

final class CommitmentCreditController extends Controller
{
    public function index(CreditService $service): JsonResponse
    {
        return response()->json([
            'data' => CommitmentCredit::query()->orderBy('number')->get()->map(fn (CommitmentCredit $c) => $c->only([
                'id', 'number', 'name', 'credit_type', 'expense_kind', 'gross_cents', 'contributions_cents', 'status',
            ]) + [
                'decided_on' => $c->decided_on->toDateString(),
                'settled_on' => $c->settled_on?->toDateString(),
                'accepted_on' => $c->accepted_on?->toDateString(),
                'control' => $service->control($c),
            ]),
        ]);
    }
}
