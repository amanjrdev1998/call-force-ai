<?php

namespace App\Http\Controllers;

use App\Models\CallTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FinanceController extends Controller
{
    /** GET /api/finance — per-call ledger with filters. */
    public function index(Request $request)
    {
        $query = CallTransaction::with(['organization:id,name', 'agent:id,name']);
        $this->applyFilters($query, $request);

        return $query->orderByDesc('called_at')->paginate($request->integer('per_page', 25));
    }

    /**
     * GET /api/finance/totals — totals + org-wise totals with margin%.
     * profit_filter: all | profit (profit>0) | loss (profit<0).
     * All aggregation in SQL.
     */
    public function totals(Request $request)
    {
        $query = CallTransaction::query();
        $this->applyFilters($query, $request);

        if ($request->string('profit_filter')->toString() === 'profit') {
            $query->where('profit', '>', 0);
        } elseif ($request->string('profit_filter')->toString() === 'loss') {
            $query->where('profit', '<', 0);
        }

        $totals = (clone $query)->selectRaw(
            'COUNT(*) as calls, COALESCE(SUM(revenue),0) as revenue, COALESCE(SUM(cost),0) as cost, COALESCE(SUM(profit),0) as profit'
        )->first();

        $byOrg = (clone $query)
            ->selectRaw('organization_id, COUNT(*) as calls, COALESCE(SUM(revenue),0) as revenue, COALESCE(SUM(cost),0) as cost, COALESCE(SUM(profit),0) as profit')
            ->groupBy('organization_id')->with('organization:id,name')->get()
            ->map(function ($row) {
                $revenue = (float) $row->revenue;
                return [
                    'organization_id' => $row->organization_id,
                    'organization_name' => $row->organization?->name,
                    'calls' => (int) $row->calls,
                    'revenue' => $revenue,
                    'cost' => (float) $row->cost,
                    'profit' => (float) $row->profit,
                    // margin% = profit / revenue * 100 (0 when no revenue)
                    'margin_percent' => $revenue > 0 ? round((float) $row->profit / $revenue * 100, 2) : 0,
                ];
            });

        $revenue = (float) $totals->revenue;

        return response()->json([
            'totals' => [
                'calls' => (int) $totals->calls,
                'revenue' => $revenue,
                'cost' => (float) $totals->cost,
                'profit' => (float) $totals->profit,
                'margin_percent' => $revenue > 0 ? round((float) $totals->profit / $revenue * 100, 2) : 0,
            ],
            'by_organization' => $byOrg,
        ]);
    }

    private function applyFilters($query, Request $request): void
    {
        if ($request->filled('organization_id')) {
            $query->where('organization_id', $request->integer('organization_id'));
        }
        if ($request->filled('agent_id')) {
            $query->where('agent_id', $request->integer('agent_id'));
        }
        if ($request->filled('from')) {
            $query->whereDate('called_at', '>=', $request->date('from'));
        }
        if ($request->filled('to')) {
            $query->whereDate('called_at', '<=', $request->date('to'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }
    }

    /** GET /api/finance/export — CSV, streamed in chunks. */
    public function export(Request $request)
    {
        $filename = 'finance-' . now()->format('Y-m-d') . '.csv';
        $headers = ['Content-Type' => 'text/csv', 'Content-Disposition' => "attachment; filename=\"{$filename}\""];

        return response()->stream(function () use ($request) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['id', 'organization_id', 'agent_id', 'campaign_id', 'duration_seconds', 'cost', 'revenue', 'profit', 'status', 'called_at']);
            $query = CallTransaction::query();
            $this->applyFilters($query, $request);
            $query->orderBy('id')->chunk(1000, function ($rows) use ($out) {
                foreach ($rows as $r) {
                    fputcsv($out, [$r->id, $r->organization_id, $r->agent_id, $r->campaign_id,
                        $r->duration_seconds, $r->cost, $r->revenue, $r->profit, $r->status, $r->called_at]);
                }
            });
            fclose($out);
        }, 200, $headers);
    }
}
