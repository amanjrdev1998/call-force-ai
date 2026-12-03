<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('agents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone_number')->nullable();
            $table->string('voice')->default('en-US-female-1');
            $table->json('languages')->nullable(); // ["en","hi"]
            $table->string('direction')->default('outbound'); // inbound | outbound
            $table->string('call_type')->default('web'); // sip | web
            $table->string('status')->default('active'); // active | inactive
            $table->boolean('transfer_enabled')->default(false);
            $table->string('transfer_number')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index('organization_id');
            $table->index('status');
            $table->index('direction');
            $table->index('call_type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agents');
    }
};
