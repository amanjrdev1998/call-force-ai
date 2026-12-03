<?php

namespace App\Services;

/**
 * Fake dialer — stands in for a real telephony provider (Twilio/Telnyx).
 * Random outcome, weighted like a real list: most calls answer, some decline,
 * some fail, some ring out. Answered calls get a realistic duration and a
 * per-call cost/revenue, so the finance ledger has real-looking data.
 */
class FakeDialer
{
    /**
     * @return array{outcome: string, duration_seconds: int, cost: float, revenue: float}
     * outcome: answered | declined | failed | unanswered
     */
    public function dial(string $phone): array
    {
        $roll = random_int(1, 100);

        if ($roll <= 55) {
            $duration = random_int(30, 180);
            $cost = round($duration * 0.02, 2);      // $0.02/sec provider cost
            $revenue = round($duration * 0.05, 2);   // $0.05/sec charged to org
            return ['outcome' => 'answered', 'duration_seconds' => $duration, 'cost' => $cost, 'revenue' => $revenue];
        }
        if ($roll <= 70) {
            return ['outcome' => 'declined', 'duration_seconds' => 0, 'cost' => 0.05, 'revenue' => 0.10];
        }
        if ($roll <= 85) {
            return ['outcome' => 'unanswered', 'duration_seconds' => 0, 'cost' => 0.02, 'revenue' => 0.05];
        }

        return ['outcome' => 'failed', 'duration_seconds' => 0, 'cost' => 0.00, 'revenue' => 0.00];
    }
}
