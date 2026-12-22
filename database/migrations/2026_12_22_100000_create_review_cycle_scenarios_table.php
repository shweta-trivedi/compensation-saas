<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Budget scenarios of a review cycle (spec P2 Part D, C-10): "what would 5% / 7% / 10% and
 * these promotions cost?". Results are worked out on the fly from the cycle's participants.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_cycle_scenarios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('review_cycle_id')->constrained('review_cycles')->cascadeOnDelete();
            $table->string('name', 80);
            $table->jsonb('settings')->default('{}');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('review_cycle_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_cycle_scenarios');
    }
};
