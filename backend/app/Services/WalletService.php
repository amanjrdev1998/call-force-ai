<?php

namespace App\Services;

use App\Models\Organization;
use App\Models\Payment;
use App\Models\StripeEvent;
use Illuminate\Support\Facades\DB;

/**
 * Credits an organization's wallet for a paid package — exactly once per
 * payment. Two guards, either one alone stops a double credit:
 *  1. Stripe event id is UNIQUE in stripe_events (a retried webhook carries
 *     the SAME event id, so the second delivery is ignored).
 *  2. A payment already marked `paid` is never credited again, even if a
 *     webhook arrives with a different (forged / re-generated) event id.
 * Returns true if this call did the crediting, false if it was a duplicate.
 */
class WalletService
{
    public function creditForPayment(Payment $payment, string $eventId, string $eventType): bool
    {
        return DB::transaction(function () use ($payment, $eventId, $eventType) {
            // Lock the payment row first: two concurrent webhooks serialize here.
            $payment = Payment::where('id', $payment->id)->lockForUpdate()->firstOrFail();

            // Guard 2: already paid — never credit twice for one payment.
            if ($payment->status === 'paid') {
                return false;
            }

            // Guard 1: duplicate Stripe event id — retried webhook delivery.
            if (StripeEvent::where('event_id', $eventId)->exists()) {
                return false;
            }

            StripeEvent::create([
                'event_id' => $eventId,
                'type' => $eventType,
                'payment_id' => $payment->id,
            ]);

            // Lock the org row so two webhooks cannot race on the balance.
            $org = Organization::where('id', $payment->organization_id)->lockForUpdate()->firstOrFail();
            $org->wallet_balance = round((float) $org->wallet_balance + $payment->credits, 2);
            $org->save();

            $payment->update(['status' => 'paid', 'stripe_event_id' => $eventId]);

            return true;
        });
    }
}
