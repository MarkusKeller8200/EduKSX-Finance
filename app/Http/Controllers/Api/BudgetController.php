<?php

namespace App\Http\Controllers\Api;

use App\Finance\BudgetService;
use App\Http\Controllers\Controller;
use App\Models\Budget;
use Illuminate\Http\JsonResponse;

final class BudgetController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => Budget::query()->orderByDesc('year')->get()->map(fn (Budget $b) => [
                'id' => $b->id, 'year' => $b->year, 'title' => $b->title, 'updated_at' => $b->updated_at?->toIso8601String(),
            ]),
        ]);
    }

    public function show(Budget $budget, BudgetService $service): JsonResponse
    {
        return response()->json(['data' => ['id' => $budget->id, 'year' => $budget->year, 'title' => $budget->title] + $service->overview($budget)]);
    }
}
