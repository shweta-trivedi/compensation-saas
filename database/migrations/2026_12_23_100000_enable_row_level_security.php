<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Row-level security on every table with company data (Q-02). See App\Domain\Tenancy\RowLevelSecurity.
 *
 * FORCE makes the policy apply to the table owner too, which is the app's own database user.
 * Superusers always bypass row-level security, so the app must never connect as one.
 */
return new class extends Migration
{
    private const TABLES = [
        'business_units', 'cost_centers', 'departments', 'divisions', 'grades', 'job_families',
        'job_levels', 'locations',
        'employees', 'employee_compensations', 'employee_pay_components', 'employee_ratings',
        'import_batches', 'import_mappings', 'import_rows',
        'salary_bands', 'exchange_rates', 'performance_ratings',
        'review_cycles', 'review_cycle_participants', 'review_cycle_budgets', 'review_cycle_events',
        'review_cycle_scenarios', 'merit_grid_cells',
    ];

    private const RULE = "current_setting('app.rls_bypass', true) = 'on'"
        ." or tenant_id = nullif(current_setting('app.tenant_id', true), '')::bigint";

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::TABLES as $table) {
            DB::statement("alter table {$table} enable row level security");
            DB::statement("alter table {$table} force row level security");
            DB::statement("drop policy if exists tenant_isolation on {$table}");
            DB::statement('create policy tenant_isolation on '.$table.' using ('.self::RULE.') with check ('.self::RULE.')');
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::TABLES as $table) {
            DB::statement("drop policy if exists tenant_isolation on {$table}");
            DB::statement("alter table {$table} no force row level security");
            DB::statement("alter table {$table} disable row level security");
        }
    }
};
