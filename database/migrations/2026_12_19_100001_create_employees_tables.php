<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Expression;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('employee_code', 50);
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->string('email')->nullable();
            $table->string('job_title', 150)->nullable();
            $table->foreignId('department_id')->nullable()->constrained('departments')->nullOnDelete();
            $table->foreignId('location_id')->nullable()->constrained('locations')->nullOnDelete();
            $table->foreignId('job_family_id')->nullable()->constrained('job_families')->nullOnDelete();
            $table->foreignId('job_level_id')->nullable()->constrained('job_levels')->nullOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('employment_type', 20)->default('full_time');
            $table->string('status', 20)->default('active');
            $table->date('hire_date');
            $table->date('termination_date')->nullable();
            $table->jsonb('custom_fields')->default(new Expression("'{}'::jsonb"));
            $table->string('source', 20)->default('manual');
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'employee_code']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'department_id']);
        });

        DB::statement('CREATE UNIQUE INDEX employees_tenant_email_unique ON employees (tenant_id, lower(email)) WHERE email IS NOT NULL AND deleted_at IS NULL');
        DB::statement('ALTER TABLE employees ADD CONSTRAINT employees_not_own_manager CHECK (manager_id IS NULL OR manager_id <> id)');

        // Needed for the "no overlapping salary periods" exclusion constraint below.
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

        Schema::create('employee_compensations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->decimal('base_salary', 15, 2);
            $table->char('currency', 3);
            $table->string('reason', 20);
            $table->unsignedBigInteger('import_batch_id')->nullable()->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'effective_from']);
        });

        DB::statement('ALTER TABLE employee_compensations ADD CONSTRAINT employee_compensations_positive CHECK (base_salary > 0)');
        DB::statement('ALTER TABLE employee_compensations ADD CONSTRAINT employee_compensations_dates CHECK (effective_to IS NULL OR effective_to >= effective_from)');
        // Salary history: one employee can never have two salary records covering the same day.
        DB::statement(<<<'SQL'
            ALTER TABLE employee_compensations ADD CONSTRAINT employee_compensations_no_overlap
            EXCLUDE USING gist (employee_id WITH =, daterange(effective_from, effective_to, '[]') WITH &&)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_compensations');
        Schema::dropIfExists('employees');
    }
};
