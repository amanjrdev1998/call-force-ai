<?php

namespace App\Services;

use App\Models\Package;
use Stripe\Checkout\Session;
use Stripe\StripeClient;

/**
 * Creates a Stripe Checkout Session in TEST mode.
 * If no real test secret is configured (placeholder keys), returns a fake
 * session instead of calling Stripe — the demo still works end-to-end via
 * POST /api/payments/{id}/simulate-success. Never throws for missing keys.
 */
class StripeService
{
    public function isConfigured(): bool
    {
        $key = config('services.stripe.secret');
        // Placeholder in .env.example is "your_stripe_test_secret_key_here"
        // (no sk_test_ prefix, so GitHub push protection does not flag it).
        return $key && ! str_contains($key, 'XXXX') && ! str_contains($key, 'your_stripe');
    }

    /** @return array{session_id: string, checkout_url: string|null} */
    public function createCheckoutSession(Package $package, int $paymentId): array
    {
        if (! $this->isConfigured()) {
            return [
                'session_id' => 'cs_test_fake_' . $paymentId . '_' . bin2hex(random_bytes(6)),
                'checkout_url' => null,
            ];
        }

        $client = new StripeClient(config('services.stripe.secret'));
        $session = $client->checkout->sessions->create([
            'mode' => 'payment',
            'success_url' => config('app.frontend_url', 'http://127.0.0.1:3000') . '/packages?payment=success',
            'cancel_url' => config('app.frontend_url', 'http://127.0.0.1:3000') . '/packages?payment=cancelled',
            'line_items' => [[
                'price_data' => [
                    'currency' => 'usd',
                    'unit_amount' => (int) round((float) $package->price * 100),
                    'product_data' => ['name' => $package->name . ' — ' . $package->credits . ' credits'],
                ],
                'quantity' => 1,
            ]],
            'metadata' => ['payment_id' => (string) $paymentId, 'package_id' => (string) $package->id],
        ]);

        return ['session_id' => $session->id, 'checkout_url' => $session->url];
    }

    /** Verify a webhook signature; returns the Stripe Event or null. */
    public function verifyWebhook(string $payload, ?string $signature): ?\Stripe\Event
    {
        $secret = config('services.stripe.webhook_secret');
        if (! $secret || str_contains($secret, 'XXXX') || str_contains($secret, 'your_stripe') || ! $signature) {
            return null; // No secret configured: caller falls back to payload parsing.
        }

        try {
            return \Stripe\Webhook::constructEvent($payload, $signature, $secret);
        } catch (\Throwable) {
            return null;
        }
    }
}
