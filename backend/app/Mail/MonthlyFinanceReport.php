<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/** Queued monthly finance email (mail driver `log` by default in dev). */
class MonthlyFinanceReport extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public array $totals, public string $month) {}

    public function build(): static
    {
        return $this->subject('Call Force AI — Finance report for ' . $this->month)
            ->html(
                '<h1>Finance report — ' . e($this->month) . '</h1>'
                . '<p>Calls: ' . $this->totals['calls'] . '</p>'
                . '<p>Revenue: $' . number_format($this->totals['revenue'], 2) . '</p>'
                . '<p>Cost: $' . number_format($this->totals['cost'], 2) . '</p>'
                . '<p>Profit: $' . number_format($this->totals['profit'], 2) . '</p>'
                . '<p>Margin: ' . $this->totals['margin_percent'] . '%</p>'
            );
    }
}
