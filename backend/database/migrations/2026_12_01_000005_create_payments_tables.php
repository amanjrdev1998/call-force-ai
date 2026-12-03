<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('package_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 10, 2);
            $table->integer('credits');
            $table->string('status')->default('pending'); // pending | paid | failed
            $table->string('stripe_session_id')->nullable()->index();
            $table->string('stripe_event_id')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'created_at']);
        });

        // Every Stripe webhook event we have processed, by Stripe's event id.
        // The UNIQUE key is what makes the webhook idempotent.
        Schema::create('stripe_events', function (Blueprint $table) {
            $table->id();
            $table->string('event_id')->unique();
            $table->string('type');
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        // Gateway keys, encrypted at rest. Never returned in full via API.
        Schema::create('gateway_settings', function (Blueprint $table) {
            $table->id();
            $table->string('provider')->unique(); // stripe
            $table->text('secret_key')->nullable(); // encrypted cast on model
            $table->text('publishable_key')->nullable();
            $table->text('webhook_secret')->nullable(); // encrypted cast on model
            $table->boolean('test_mode')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gateway_settings');
        Schema::dropIfExists('stripe_events');
        Schema::dropIfExists('payments');
    }
};
