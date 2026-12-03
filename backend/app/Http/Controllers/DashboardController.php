<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\CallTransaction;
use App\Models\Organization;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    /** GET /api/dashboard — all aggregates in SQL, no full-table PHP loops. */
    public function __invoke()
    {
        $monthStart = now()->startOfMonth();

        $month = CallTransaction::where('called_at', '>=', $monthStart)
            ->selectRaw('COUNT(*) as calls, COALESCE(SUM(revenue),0) as revenue, COALESCE(SUM(cost),0) as cost, COALESCE(SUM(profit),0) as profit')
            ->first();

        // Last 12 months, revenue vs cost per month (single GROUP BY query).
        $monthly = CallTransaction::selectRaw("DATE_FORMAT(called_at, '%Y-%m') as month, COALESCE(SUM(revenue),0) as revenue, COALESCE(SUM(cost),0) as cost, COALESCE(SUM(profit),0) as profit")
            ->where('called_at', '>=', now()->subMonths(11)->startOfMonth())
            ->groupBy('month')->orderBy('month')->get();

        return response()->json([
            'organizations' => [
                'total' => Organization::count(),
                'active' => Organization::where('status', 'active')->count(),
                'inactive' => Organization::where('status', 'inactive')->count(),
            ],
            'agents' => [
                'total' => Agent::count(),
                'active' => Agent::where('status', 'active')->count(),
            ],
            'calls_this_month' => (int) $month->calls,
            'revenue_this_month' => (float) $month->revenue,
            'cost_this_month' => (float) $month->cost,
            'profit_this_month' => (float) $month->profit,
            'monthly' => $monthly,
        ]);
    }
}
