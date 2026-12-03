<?php

namespace App\Jobs;

use App\Models\CallTransaction;
use App\Models\Campaign;
use App\Models\CampaignContact;
use App\Services\FakeDialer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * Dials one campaign. Picks up to `concurrency_limit` pending contacts per
 * run (the per-organization concurrency limit), dials each with FakeDialer,
 * records the outcome, and — while the campaign is still active and pending
 * contacts remain — re-dispatches itself so the queue keeps working through
 * the list. Pause/stop are checked before every batch, so a paused campaign
 * stops picking up new contacts immediately.
 */
class DialCampaignJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $campaignId) {}

    public function handle(FakeDialer $dialer): void
    {
        $campaign = Campaign::find($this->campaignId);
        if (! $campaign || $campaign->status !== 'active') {
            return; // paused / stopped / completed: do not dial
        }

        // Per-organization concurrency: never more than `concurrency_limit`
        // contacts of THIS campaign in flight at once. We process them
        // sequentially in batches of that size (database queue, no Redis).
        $contacts = CampaignContact::where('campaign_id', $campaign->id)
            ->where('status', 'pending')
            ->orderBy('id')
            ->limit($campaign->concurrency_limit)
            ->get();

        if ($contacts->isEmpty()) {
            $campaign->update(['status' => 'completed']);
            return;
        }

        foreach ($contacts as $contact) {
            // Re-check: a pause/stop that landed mid-batch must stop us.
            $campaign->refresh();
            if ($campaign->status !== 'active') {
                return;
            }

            $result = $dialer->dial($contact->phone);
            $status = match ($result['outcome']) {
                'answered' => 'ended',
                default => $result['outcome'],
            };

            DB::transaction(function () use ($contact, $campaign, $result, $status) {
                $contact->update([
                    'status' => $status,
                    'attempts' => $contact->attempts + 1,
                    'duration_seconds' => $result['duration_seconds'],
                ]);
                CallTransaction::create([
                    'organization_id' => $campaign->organization_id,
                    'agent_id' => $campaign->agent_id,
                    'campaign_id' => $campaign->id,
                    'duration_seconds' => $result['duration_seconds'],
                    'cost' => $result['cost'],
                    'revenue' => $result['revenue'],
                    'status' => $status,
                    'called_at' => now(),
                ]);
                $campaign->increment('processed_contacts');
            });
        }

        // More to do? Re-queue ourselves. (Queue worker must be running:
        // php artisan queue:work)
        $remaining = CampaignContact::where('campaign_id', $campaign->id)
            ->where('status', 'pending')->exists();
        if ($remaining && Campaign::where('id', $campaign->id)->where('status', 'active')->exists()) {
            self::dispatch($campaign->id);
        } elseif (! $remaining) {
            $campaign->update(['status' => 'completed']);
        }
    }
}
