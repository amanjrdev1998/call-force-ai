<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\GatewaySetting;
use App\Models\Package;
use App\Models\Payment;
use App\Services\StripeService;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentController extends Controller
{
    /** GET /api/payments — purchase history across packages. */
    public function index(Request $request)
    {
        $query = Payment::with(['organization:id,name', 'package:id,name']);
        if ($request->filled('organization_id')) {
            $query->where('organization_id', $request->integer('organization_id'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        return $query->orderByDesc('created_at')->paginate($request->integer('per_page', 15));
    }

    /**
     * POST /api/packages/{package}/checkout {organization_id}
     * Creates a pending Payment + a Stripe Checkout Session (test mode).
     */
    public function checkout(Request $request, Package $package, StripeService $stripe)
    {
        $data = $request->validate(['organization_id' => 'required|exists:organizations,id']);
        if ($package->status !== 'active') {
            return response()->json(['message' => 'Package is inactive'], 422);
        }

        $payment = Payment::create([
            'organization_id' => $data['organization_id'],
            'package_id' => $package->id,
            'amount' => $package->price,
            'credits' => $package->credits,
            'status' => 'pending',
        ]);

        $session = $stripe->createCheckoutSession($package, $payment->id);
        $payment->update(['stripe_session_id' => $session['session_id']]);

        return response()->json([
            'payment_id' => $payment->id,
            'checkout_url' => $session['checkout_url'],
            'stripe_session_id' => $session['session_id'],
            'stripe_configured' => $stripe->isConfigured(),
            'message' => $stripe->isConfigured()
                ? 'Complete payment in Stripe Checkout (test mode).'
                : 'No real Stripe test keys configured — use simulate-success to demo the webhook flow.',
        ], 201);
    }

    /**
     * POST /api/payments/{payment}/simulate-success
     * Demo helper (no real Stripe keys needed): acts like Stripe delivering a
     * checkout.session.completed webhook with a fresh unique event id.
     */
    public function simulateSuccess(Request $request, Payment $payment, WalletService $wallet)
    {
        if ($payment->status === 'paid') {
            return response()->json(['message' => 'Payment already paid', 'payment' => $payment], 200);
        }
        $eventId = 'evt_sim_' . $payment->id . '_' . bin2hex(random_bytes(8));
        $credited = $wallet->creditForPayment($payment, $eventId, 'checkout.session.completed');
        AuditLog::record($request->user(), 'payment.simulated', $payment, ['event_id' => $eventId]);

        return response()->json([
            'message' => $credited ? 'Wallet credited' : 'Duplicate event — not credited again',
            'credited' => $credited,
            'event_id' => $eventId,
            'payment' => $payment->fresh(),
            'wallet_balance' => $payment->organization()->first()->wallet_balance,
        ]);
    }

    /**
     * POST /api/webhooks/stripe — public (no auth). Verifies the signature
     * when a webhook secret is configured; credits the wallet exactly once
     * per Stripe event id (see WalletService).
     */
    public function webhook(Request $request, StripeService $stripe, WalletService $wallet)
    {
        $payload = $request->getContent();
        $signature = $request->header('Stripe-Signature');
        $event = $stripe->verifyWebhook($payload, $signature);

        if ($event) {
            $eventId = $event->id;
            $type = $event->type;
            $sessionId = $event->data->object->id ?? null;
            $paymentId = $event->data->object->metadata->payment_id ?? null;
        } else {
            // No secret configured / test harness posts raw JSON.
            $data = json_decode($payload, true) ?? [];
            $eventId = $data['id'] ?? null;
            $type = $data['type'] ?? 'checkout.session.completed';
            $sessionId = $data['data']['object']['id'] ?? ($data['session_id'] ?? null);
            $paymentId = $data['data']['object']['metadata']['payment_id'] ?? ($data['payment_id'] ?? null);
            if (! $eventId) {
                return response()->json(['message' => 'Missing event id'], 400);
            }
        }

        if ($type !== 'checkout.session.completed') {
            return response()->json(['message' => 'Event ignored: ' . $type], 200);
        }

        $payment = $paymentId
            ? Payment::find($paymentId)
            : Payment::where('stripe_session_id', $sessionId)->first();
        if (! $payment) {
            return response()->json(['message' => 'Payment not found'], 404);
        }

        $credited = $wallet->creditForPayment($payment, $eventId, $type);

        return response()->json([
            'message' => $credited ? 'Wallet credited' : 'Duplicate event — ignored',
            'credited' => $credited,
        ], 200);
    }

    /** GET /api/settings/gateway — masked keys only, never in full. */
    public function gatewaySettings()
    {
        $setting = GatewaySetting::firstOrCreate(['provider' => 'stripe'], ['test_mode' => true]);

        return response()->json($setting->masked());
    }

    /** PUT /api/settings/gateway — store keys encrypted. */
    public function updateGatewaySettings(Request $request)
    {
        $data = $request->validate([
            'secret_key' => 'nullable|string',
            'publishable_key' => 'nullable|string',
            'webhook_secret' => 'nullable|string',
            'test_mode' => 'boolean',
        ]);
        $setting = GatewaySetting::firstOrCreate(['provider' => 'stripe']);
        $setting->update(array_filter($data, fn ($v) => $v !== null));
        AuditLog::record($request->user(), 'settings.gateway.updated', $setting);

        return response()->json($setting->masked());
    }
}
