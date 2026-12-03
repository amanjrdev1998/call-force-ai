<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Package;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebhookIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_stripe_event_twice_credits_wallet_only_once(): void
    {
        (new RolePermissionSeeder)->run();
        $org = Organization::factory()->create(['wallet_balance' => 0]);
        $package = Package::create(['name' => 'Growth', 'price' => 99, 'credits' => 2500, 'status' => 'active']);
        $payment = Payment::create([
            'organization_id' => $org->id, 'package_id' => $package->id,
            'amount' => 99, 'credits' => 2500, 'status' => 'pending',
            'stripe_session_id' => 'cs_test_123',
        ]);

        $payload = [
            'id' => 'evt_test_abc123',
            'type' => 'checkout.session.completed',
            'data' => ['object' => ['id' => 'cs_test_123', 'metadata' => ['payment_id' => (string) $payment->id]]],
        ];

        // Same event delivered twice (Stripe retries webhooks).
        $first = $this->postJson('/api/webhooks/stripe', $payload);
        $first->assertOk()->assertJson(['credited' => true]);

        $second = $this->postJson('/api/webhooks/stripe', $payload);
        $second->assertOk()->assertJson(['credited' => false]);

        $this->assertEquals(2500, (float) $org->fresh()->wallet_balance);
        $this->assertEquals(1, \App\Models\StripeEvent::where('event_id', 'evt_test_abc123')->count());
        $this->assertEquals('paid', $payment->fresh()->status);
    }

    public function test_simulate_success_is_also_idempotent(): void
    {
        (new RolePermissionSeeder)->run();
        $admin = User::factory()->create();
        $admin->roles()->attach(\App\Models\Role::where('name', 'Super Admin')->first());
        $org = Organization::factory()->create(['wallet_balance' => 100]);
        $package = Package::create(['name' => 'Starter', 'price' => 49, 'credits' => 1000, 'status' => 'active']);
        $payment = Payment::create([
            'organization_id' => $org->id, 'package_id' => $package->id,
            'amount' => 49, 'credits' => 1000, 'status' => 'pending',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/payments/' . $payment->id . '/simulate-success')
            ->assertOk()->assertJson(['credited' => true]);
        // Second call: already paid, must not credit again.
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/payments/' . $payment->id . '/simulate-success')
            ->assertOk();
        $this->assertEquals(1100, (float) $org->fresh()->wallet_balance);
    }
}
