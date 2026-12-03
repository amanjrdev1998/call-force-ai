<?php

namespace App\Console\Commands;

use App\Mail\MonthlyFinanceReport;
use App\Models\CallTransaction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * php artisan finance:monthly-report [--month=2026-11]
 * Queues the monthly finance email to the finance team.
 * Scheduled monthly in routes/console.php.
 */
class SendMonthlyFinanceReport extends Command
{
    protected $signature = 'finance:monthly-report {--month=}';
    protected $description = 'Queue the monthly finance report email';

    public function handle(): int
    {
        $month = $this->option('month') ?: now()->subMonth()->format('Y-m');
        [$year, $m] = explode('-', $month);
        $start = now()->setDate((int) $year, (int) $m, 1)->startOfMonth();
        $end = (clone $start)->endOfMonth();

        $row = CallTransaction::whereBetween('called_at', [$start, $end])
            ->selectRaw('COUNT(*) as calls, COALESCE(SUM(revenue),0) as revenue, COALESCE(SUM(cost),0) as cost, COALESCE(SUM(profit),0) as profit')
            ->first();
        $revenue = (float) $row->revenue;
        $totals = [
            'calls' => (int) $row->calls,
            'revenue' => $revenue,
            'cost' => (float) $row->cost,
            'profit' => (float) $row->profit,
            'margin_percent' => $revenue > 0 ? round((float) $row->profit / $revenue * 100, 2) : 0,
        ];

        Mail::to(config('mail.from.address'))->queue(new MonthlyFinanceReport($totals, $month));
        $this->info("Monthly finance report for {$month} queued ({$totals['calls']} calls, profit \${$totals['profit']}).");

        return self::SUCCESS;
    }
}
