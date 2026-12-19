<?php

namespace App\Domain\Tenancy\Authorization;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Single source of truth for the roles and permissions every company gets.
 *
 * Roles are global (tenant_id = null in the roles table); role *assignments*
 * are stored per company in model_has_roles.tenant_id.
 */
final class Roles
{
    public const ORG_ADMIN = 'org-admin';

    public const HR_ADMIN = 'hr-admin';

    public const COMP_MANAGER = 'compensation-manager';

    public const DEPT_MANAGER = 'department-manager';

    public const FINANCE_APPROVER = 'finance-approver';

    public const EXEC_VIEWER = 'executive-viewer';

    /**
     * Human-readable labels, in display order.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            self::ORG_ADMIN => 'Org Admin',
            self::HR_ADMIN => 'HR Admin',
            self::COMP_MANAGER => 'Compensation Manager',
            self::DEPT_MANAGER => 'Department Manager',
            self::FINANCE_APPROVER => 'Finance Approver',
            self::EXEC_VIEWER => 'Executive Viewer',
        ];
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return array_keys(self::labels());
    }

    /**
     * Every permission in the system, grouped by module.
     *
     * @return list<string>
     */
    public static function permissions(): array
    {
        return [
            'company.manage',
            'users.view',
            'users.invite',
            'users.manage',
            'billing.manage',
            'employees.view',
            'employees.manage',
            'employees.import',
            'employees.view-sensitive',
            'salaries.view',
            'bands.manage',
            'cycles.manage',
            'cycles.approve-hr',
            'cycles.approve-finance',
            'budgets.view',
            'budgets.manage',
            'worksheets.edit-own-team',
            'promotions.nominate',
            'promotions.approve-hr',
            'promotions.approve-finance',
            'reports.view',
        ];
    }

    /**
     * Which permissions each role has.
     *
     * @return array<string, list<string>>
     */
    public static function matrix(): array
    {
        return [
            self::ORG_ADMIN => self::permissions(),
            self::HR_ADMIN => [
                'users.view', 'employees.view', 'employees.manage', 'employees.import', 'employees.view-sensitive', 'salaries.view',
                'bands.manage', 'cycles.manage', 'cycles.approve-hr', 'budgets.view',
                'promotions.nominate', 'promotions.approve-hr', 'reports.view',
            ],
            self::COMP_MANAGER => [
                'employees.view', 'salaries.view', 'bands.manage', 'cycles.manage',
                'budgets.view', 'budgets.manage', 'reports.view',
            ],
            self::DEPT_MANAGER => [
                'employees.view', 'worksheets.edit-own-team', 'promotions.nominate',
            ],
            self::FINANCE_APPROVER => [
                'salaries.view', 'budgets.view', 'cycles.approve-finance', 'promotions.approve-finance', 'reports.view',
            ],
            self::EXEC_VIEWER => [
                'budgets.view', 'reports.view',
            ],
        ];
    }

    /**
     * Create or update all roles and permissions. Safe to run repeatedly.
     */
    public static function sync(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $previousTeam = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId(null);
        $registrar->forgetCachedPermissions();

        foreach (self::permissions() as $name) {
            Permission::findOrCreate($name, 'web');
        }

        foreach (self::matrix() as $roleName => $permissions) {
            $role = Role::findOrCreate($roleName, 'web');
            $role->syncPermissions($permissions);
        }

        $registrar->forgetCachedPermissions();
        $registrar->setPermissionsTeamId($previousTeam);
    }
}
