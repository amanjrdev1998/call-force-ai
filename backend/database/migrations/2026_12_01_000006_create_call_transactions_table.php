<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per call = the finance ledger. profit is STORED (= revenue - cost)
        // so totals are a single SQL SUM, not a PHP loop over 20k rows.
        Schema::create('call_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            // campaign_id FK is added in the campaigns migration (000007),
            // because campaigns are created after this table. Column only here.
            $table->unsignedBigInteger('campaign_id')->nullable();
            $table->integer('duration_seconds')->default(0);
            $table->decimal('cost', 10, 2)->default(0);
            $table->decimal('revenue', 10, 2)->default(0);
            $table->decimal('profit', 10, 2)->default(0);
            $table->string('status')->default('ended'); // ended | declined | failed | unanswered
            $table->timestamp('called_at')->nullable();
            $table->timestamps();
            $table->index('organization_id');
            $table->index('agent_id');
            $table->index('called_at');
            $table->index('profit');
            $table->index(['organization_id', 'called_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_transactions');
    }
};
