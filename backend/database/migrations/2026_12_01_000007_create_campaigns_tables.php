<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('outbound_number');
            $table->string('status')->default('draft'); // draft|active|paused|stopped|completed
            $table->integer('concurrency_limit')->default(5);
            $table->integer('total_contacts')->default(0);
            $table->integer('processed_contacts')->default(0);
            $table->timestamps();
            $table->index('organization_id');
            $table->index('agent_id');
            $table->index('status');
        });

        // FK from call_transactions (created in 000006) to campaigns.
        Schema::table('call_transactions', function (Blueprint $table) {
            $table->foreign('campaign_id')->references('id')->on('campaigns')->nullOnDelete();
        });

        Schema::create('campaign_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained()->cascadeOnDelete();
            $table->string('phone');
            $table->string('name')->nullable();
            $table->json('context')->nullable(); // {context: "...", ...custom columns}
            $table->json('custom_fields')->nullable();
            $table->string('status')->default('pending');
            // pending|dialing|in_progress|ended|declined|unanswered|failed|cancelled
            $table->integer('attempts')->default(0);
            $table->integer('duration_seconds')->default(0);
            $table->timestamps();
            $table->index(['campaign_id', 'status']);
            $table->index('phone');
        });
    }

    public function down(): void
    {
        Schema::table('call_transactions', function (Blueprint $table) {
            $table->dropForeign(['campaign_id']);
        });
        Schema::dropIfExists('campaign_contacts');
        Schema::dropIfExists('campaigns');
    }
};
