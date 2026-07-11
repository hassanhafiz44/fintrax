<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BudgetResource;
use App\Http\Resources\LoanResource;
use App\Http\Resources\TransactionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = $request->user();

        $monthIncome = (float) $user->transactions()
            ->where('type', 'income')
            ->whereMonth('transacted_at', now()->month)
            ->whereYear('transacted_at', now()->year)
            ->sum('amount');

        $monthExpense = (float) $user->transactions()
            ->where('type', 'expense')
            ->whereMonth('transacted_at', now()->month)
            ->whereYear('transacted_at', now()->year)
            ->sum('amount');

        $budgetAlerts = $user->budgets()
            ->with('category')
            ->get()
            ->filter(fn ($budget) => $budget->progress_percent >= 80)
            ->values();

        return response()->json([
            'data' => [
                'total_balance' => (float) $user->accounts()->sum('balance'),
                'month_income' => $monthIncome,
                'month_expense' => $monthExpense,
                'net_this_month' => $monthIncome - $monthExpense,
                'active_loans' => LoanResource::collection(
                    $user->loans()->where('status', 'active')->orderBy('due_date')->get(),
                ),
                'budget_alerts' => BudgetResource::collection($budgetAlerts),
                'recent_transactions' => TransactionResource::collection(
                    $user->transactions()
                        ->with(['category', 'account', 'toAccount'])
                        ->orderByDesc('transacted_at')
                        ->limit(10)
                        ->get(),
                ),
            ],
        ]);
    }
}
