<?php

use App\Domain\Tenancy\Authorization\Roles;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 1.5: complete employee profile (see docs/specs/P1.5-employee-profile.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['business_units', 'divisions', 'cost_centers'] as $name) {
            Schema::create($name, function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->string('name', 150);
                $table->timestamps();
            });
            DB::statement("CREATE UNIQUE INDEX {$name}_tenant_name_unique ON {$name} (tenant_id, lower(name))");
        }

        Schema::create('grades', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('code', 50);
            $table->string('name', 150);
            $table->unsignedSmallInteger('rank')->default(0);
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX grades_tenant_code_unique ON grades (tenant_id, lower(code))');

        Schema::table('employees', function (Blueprint $table) {
            $table->foreignId('grade_id')->nullable()->after('job_level_id')->constrained('grades')->nullOnDelete();
            $table->foreignId('business_unit_id')->nullable()->after('grade_id')->constrained('business_units')->nullOnDelete();
            $table->foreignId('division_id')->nullable()->after('business_unit_id')->constrained('divisions')->nullOnDelete();
            $table->foreignId('cost_center_id')->nullable()->after('division_id')->constrained('cost_centers')->nullOnDelete();
            $table->string('sub_function', 150)->nullable()->after('cost_center_id');
            $table->string('employee_group', 100)->nullable()->after('sub_function');
            $table->string('employee_role', 100)->nullable()->after('employee_group');
            $table->char('country_code', 2)->nullable()->after('employee_role');
            $table->string('city', 100)->nullable()->after('country_code');
            $table->string('gender', 20)->nullable()->after('city');
            $table->date('role_start_date')->nullable()->after('hire_date');
            $table->foreignId('approver_1_id')->nullable()->after('manager_id')->constrained('employees')->nullOnDelete();
            $table->foreignId('approver_2_id')->nullable()->after('approver_1_id')->constrained('employees')->nullOnDelete();
            $table->foreignId('approver_3_id')->nullable()->after('approver_2_id')->constrained('employees')->nullOnDelete();

            $table->index(['tenant_id', 'country_code']);
            $table->index(['tenant_id', 'grade_id']);
        });

        Schema::table('employee_compensations', function (Blueprint $table) {
            $table->decimal('variable_target_percent', 5, 2)->nullable()->after('currency');
        });
        DB::statement('ALTER TABLE employee_compensations ADD CONSTRAINT employee_compensations_variable_range CHECK (variable_target_percent IS NULL OR (variable_target_percent >= 0 AND variable_target_percent <= 500))');

        Schema::create('employee_pay_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('name', 100);
            $table->decimal('amount', 15, 2);
            $table->char('currency', 3);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->foreignId('import_batch_id')->nullable()->constrained('import_batches')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'effective_from']);
        });
        DB::statement('ALTER TABLE employee_pay_components ADD CONSTRAINT employee_pay_components_amount_positive CHECK (amount >= 0)');
        DB::statement('ALTER TABLE employee_pay_components ADD CONSTRAINT employee_pay_components_dates CHECK (effective_to IS NULL OR effective_to >= effective_from)');
        DB::statement("ALTER TABLE employee_pay_components ADD CONSTRAINT employee_pay_components_no_overlap EXCLUDE USING gist (employee_id WITH =, (lower(name)) WITH =, daterange(effective_from, effective_to, '[]') WITH &&)");

        Schema::create('employee_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('employees')->cascadeOnDelete();
            $table->string('period', 20);
            $table->string('rating', 100);
            $table->foreignId('import_batch_id')->nullable()->constrained('import_batches')->nullOnDelete();
            $table->timestamps();

            $table->unique(['employee_id', 'period']);
            $table->index(['tenant_id', 'period']);
        });

        Roles::sync();
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_ratings');
        Schema::dropIfExists('employee_pay_components');
        DB::statement('ALTER TABLE employee_compensations DROP CONSTRAINT IF EXISTS employee_compensations_variable_range');
        Schema::table('employee_compensations', fn (Blueprint $table) => $table->dropColumn('variable_target_percent'));
        Schema::table('employees', function (Blueprint $table) {
            foreach (['grade_id', 'business_unit_id', 'division_id', 'cost_center_id', 'approver_1_id', 'approver_2_id', 'approver_3_id'] as $fk) {
                $table->dropConstrainedForeignId($fk);
            }
            $table->dropIndex(['tenant_id', 'country_code']);
            $table->dropColumn(['sub_function', 'employee_group', 'employee_role', 'country_code', 'city', 'gender', 'role_start_date']);
        });
        Schema::dropIfExists('grades');
        Schema::dropIfExists('cost_centers');
        Schema::dropIfExists('divisions');
        Schema::dropIfExists('business_units');
    }
};
