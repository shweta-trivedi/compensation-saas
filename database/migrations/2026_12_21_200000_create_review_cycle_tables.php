<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 parts B–C: rating scale, review cycles, merit grid, participants, budgets and the
 * cycle history log (docs/specs/P2-compensation-engine.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('performance_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('label', 100);
            $table->unsignedSmallInteger('sort_order'); // 1 = best
            $table->jsonb('aliases')->default('[]');
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX performance_ratings_label_unique ON performance_ratings (tenant_id, lower(label))');

        Schema::create('review_cycles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('status', 10)->default('draft'); // draft | open | closed
            $table->char('currency', 3); // company currency when the cycle was created
            $table->date('effective_date');
            $table->string('rating_period', 50)->nullable();
            $table->date('eligibility_cutoff')->nullable(); // hired on or before
            $table->jsonb('filters')->default('{}'); // country_codes, grade_ids, department_ids, business_unit_ids
            $table->boolean('proration')->default(false);
            $table->date('proration_start')->nullable();
            $table->boolean('lump_sum_above_max')->default(false);
            $table->decimal('merit_budget_percent', 6, 3)->default(0);
            $table->decimal('promotion_budget_percent', 6, 3)->default(0);
            $table->boolean('finance_approval')->default(false);
            $table->timestamp('launched_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });
        DB::statement("ALTER TABLE review_cycles ADD CONSTRAINT review_cycles_status CHECK (status IN ('draft', 'open', 'closed'))");
        DB::statement('ALTER TABLE review_cycles ADD CONSTRAINT review_cycles_budget CHECK (merit_budget_percent BETWEEN 0 AND 100 AND promotion_budget_percent BETWEEN 0 AND 100)');
        DB::statement('ALTER TABLE review_cycles ADD CONSTRAINT review_cycles_proration CHECK (NOT proration OR (proration_start IS NOT NULL AND proration_start < effective_date))');

        Schema::create('merit_grid_cells', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('review_cycle_id')->constrained('review_cycles')->cascadeOnDelete();
            $table->foreignId('performance_rating_id')->constrained('performance_ratings')->cascadeOnDelete();
            $table->string('position', 10); // below | q1..q4 | above
            $table->decimal('guideline_percent', 6, 3);
            $table->decimal('min_percent', 6, 3);
            $table->decimal('max_percent', 6, 3);
            $table->timestamps();

            $table->unique(['review_cycle_id', 'performance_rating_id', 'position']);
        });
        DB::statement('ALTER TABLE merit_grid_cells ADD CONSTRAINT merit_grid_cells_order CHECK (min_percent >= 0 AND min_percent <= guideline_percent AND guideline_percent <= max_percent AND max_percent <= 100)');

        Schema::create('review_cycle_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('review_cycle_id')->constrained('review_cycles')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->boolean('eligible');
            $table->string('ineligible_reason', 100)->nullable();

            // Snapshot taken at launch / refresh.
            $table->foreignId('manager_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('approver_1_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('approver_2_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('approver_3_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->foreignId('grade_id')->nullable()->constrained('grades')->nullOnDelete();
            $table->char('country_code', 2)->nullable();
            $table->char('currency', 3)->nullable();
            $table->decimal('base_salary', 15, 2)->nullable();
            $table->decimal('fx_rate', 20, 8)->nullable(); // 1 unit of currency = fx_rate company currency
            $table->char('band_currency', 3)->nullable();
            $table->decimal('band_min', 15, 2)->nullable();
            $table->decimal('band_mid', 15, 2)->nullable();
            $table->decimal('band_max', 15, 2)->nullable();
            $table->decimal('compa_ratio', 6, 2)->nullable();
            $table->string('position', 10)->nullable();
            $table->foreignId('performance_rating_id')->nullable()->constrained('performance_ratings')->nullOnDelete();
            $table->string('rating_text', 100)->nullable();
            $table->decimal('proration_factor', 5, 4)->default(1);

            // Recommendation (part C), in the employee's currency.
            $table->decimal('merit_percent', 7, 3)->nullable();
            $table->decimal('merit_amount', 15, 2)->nullable();
            $table->decimal('lump_sum_amount', 15, 2)->nullable();
            $table->decimal('promotion_amount', 15, 2)->nullable();
            $table->foreignId('new_grade_id')->nullable()->constrained('grades')->nullOnDelete();
            $table->decimal('adjustment_amount', 15, 2)->nullable();
            $table->decimal('new_salary', 15, 2)->nullable();
            $table->text('comment')->nullable();
            $table->jsonb('flags')->default('[]');
            $table->string('status', 15)->default('not_started'); // not_started | draft | submitted | approved
            $table->jsonb('approval_steps')->default('[]');
            $table->unsignedSmallInteger('step')->nullable(); // index into approval_steps while submitted
            $table->timestamp('touched_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->unique(['review_cycle_id', 'employee_id']);
            $table->index(['review_cycle_id', 'manager_employee_id']);
            $table->index('employee_id');
        });

        Schema::create('review_cycle_budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('review_cycle_id')->constrained('review_cycles')->cascadeOnDelete();
            $table->foreignId('manager_employee_id')->nullable()->constrained('employees')->cascadeOnDelete();
            $table->string('pool', 10); // merit | promotion
            $table->decimal('amount', 15, 2);
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX review_cycle_budgets_unique ON review_cycle_budgets (review_cycle_id, COALESCE(manager_employee_id, 0), pool)');
        DB::statement('ALTER TABLE review_cycle_budgets ADD CONSTRAINT review_cycle_budgets_positive CHECK (amount >= 0)');

        Schema::create('review_cycle_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('review_cycle_id')->constrained('review_cycles')->cascadeOnDelete();
            $table->foreignId('participant_id')->nullable()->constrained('review_cycle_participants')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 30);
            $table->jsonb('details')->default('{}');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['review_cycle_id', 'participant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('review_cycle_events');
        Schema::dropIfExists('review_cycle_budgets');
        Schema::dropIfExists('review_cycle_participants');
        Schema::dropIfExists('merit_grid_cells');
        Schema::dropIfExists('review_cycles');
        Schema::dropIfExists('performance_ratings');
    }
};
