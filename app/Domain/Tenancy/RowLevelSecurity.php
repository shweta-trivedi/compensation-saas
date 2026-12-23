<?php

namespace App\Domain\Tenancy;

use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL row-level security: the second lock on company data, under the app's own
 * company filter (TenantScope).
 *
 * Each protected table has a policy that only lets a database session see and write rows of
 * the company in the session setting `app.tenant_id`. With no company set, it sees nothing,
 * unless `app.rls_bypass` is on. TenantContext keeps both settings in step with the company the
 * app is working for, so even a raw query or a forgotten filter cannot reach another company.
 *
 *   web request, logged in      → that company only
 *   web request, no company     → nothing (login and sign-up only touch unprotected tables)
 *   TenantContext::runAs()      → that company only, also in queue jobs and commands
 *   console / queue, no company → bypass (trusted server processes: migrations, workers)
 *   TenantContext::runAsPlatform() → bypass, for explicit cross-company platform work
 */
final class RowLevelSecurity
{
    /** Tables with company data, locked by a policy (see the enable_row_level_security migration). */
    public const TABLES = [
        'business_units', 'cost_centers', 'departments', 'divisions', 'grades', 'job_families',
        'job_levels', 'locations',
        'employees', 'employee_compensations', 'employee_pay_components', 'employee_ratings',
        'import_batches', 'import_mappings', 'import_rows',
        'salary_bands', 'exchange_rates', 'performance_ratings',
        'review_cycles', 'review_cycle_participants', 'review_cycle_budgets', 'review_cycle_events',
        'review_cycle_scenarios', 'merit_grid_cells',
    ];

    /** Tables with a tenant_id that are filtered by the app only, and why. */
    public const NOT_PROTECTED = [
        'users' => 'Login finds a user by email before the company is known. Holds no pay data.',
        'invitations' => 'An invite link is looked up by its token before the person logs in.',
        'roles' => 'Role names, shared by the permissions package; some have no company.',
        'model_has_roles' => 'Who has which role; read by the permissions package on every request.',
        'model_has_permissions' => 'Direct permissions; read by the permissions package.',
    ];

    /**
     * Point the database session at a company, or at none.
     */
    public static function apply(?int $tenantId, bool $bypass, ?Connection $connection = null): void
    {
        $connection ??= DB::connection();
        if ($connection->getDriverName() !== 'pgsql') {
            return;
        }

        try {
            $connection->select(
                "select set_config('app.tenant_id', ?, false), set_config('app.rls_bypass', ?, false)",
                [$tenantId === null ? '' : (string) $tenantId, $bypass ? 'on' : 'off'],
            );
        } catch (QueryException $e) {
            // Inside a transaction that has already failed: it is about to be rolled back, and the
            // TransactionRolledBack listener applies the settings again once it has been.
            if ($e->getCode() !== '25P02') {
                throw $e;
            }
        }
    }
}
