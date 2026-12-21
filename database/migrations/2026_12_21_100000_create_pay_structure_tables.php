<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 part A: salary bands and exchange rates (docs/specs/P2-compensation-engine.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('salary_bands', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('grade_id')->constrained('grades')->cascadeOnDelete();
            $table->char('country_code', 2);
            $table->foreignId('job_family_id')->nullable()->constrained('job_families')->cascadeOnDelete();
            $table->char('currency', 3);
            $table->decimal('min_salary', 15, 2);
            $table->decimal('mid_salary', 15, 2);
            $table->decimal('max_salary', 15, 2);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'country_code', 'grade_id']);
        });

        DB::statement('ALTER TABLE salary_bands ADD CONSTRAINT salary_bands_order CHECK (min_salary > 0 AND min_salary <= mid_salary AND mid_salary <= max_salary)');
        DB::statement('ALTER TABLE salary_bands ADD CONSTRAINT salary_bands_dates CHECK (effective_to IS NULL OR effective_to >= effective_from)');
        // One version of a band at a time for the same grade + country + job family (no family = 0).
        DB::statement("ALTER TABLE salary_bands ADD CONSTRAINT salary_bands_no_overlap EXCLUDE USING gist (
            tenant_id WITH =, grade_id WITH =, country_code WITH =, (COALESCE(job_family_id, 0)) WITH =,
            daterange(effective_from, effective_to, '[]') WITH &&)");

        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->char('currency', 3);
            $table->decimal('rate', 20, 8); // 1 unit of `currency` = `rate` units of the company currency
            $table->date('effective_from');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['tenant_id', 'currency', 'effective_from']);
        });

        DB::statement('ALTER TABLE exchange_rates ADD CONSTRAINT exchange_rates_positive CHECK (rate > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('exchange_rates');
        Schema::dropIfExists('salary_bands');
    }
};
