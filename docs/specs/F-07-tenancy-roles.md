# Spec: Multi-tenancy, company sign-up & roles (F-06 → F-09)

Status: **Implemented** (approved 2026-12-18)

## Goal

Every customer company is a **tenant**. All business data (employees, salaries, cycles, promotions…)
belongs to exactly one tenant, and a user can only ever see data from their own tenant.

## Decisions

| #   | Decision                                                                  | Why                                                                                                                                        |
| --- | ------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------ |
| D1  | **Single database, `tenant_id` column** on every tenant-owned table       | Simplest to run and back up; fine for 100s of mid-size customers. Postgres Row-Level Security added in Phase 6 as a second guard.          |
| D2  | **Own small `BelongsToTenant` trait** instead of `stancl/tenancy`         | We only need single-DB scoping; ~100 lines we fully understand vs. a large package built mainly for multi-database / domain-based tenancy. |
| D3  | **One user belongs to one tenant** (`users.tenant_id`)                    | Matches B2B HR reality; much simpler permissions. Consultants working for several companies can be added later.                            |
| D4  | **Super Admin** = `users.is_super_admin = true`, `tenant_id = null`       | Our own staff; managed later via Filament back office.                                                                                     |
| D5  | **Roles via `spatie/laravel-permission` with teams** (team = tenant)      | Battle-tested; roles are per-tenant, permissions are global.                                                                               |
| D6  | Email stays **globally unique**                                           | Login is by email only — no "choose company" step.                                                                                         |
| D7  | Sign-up creates **tenant + first user (Org Admin)** in one DB transaction | No orphan companies or users.                                                                                                              |

## Database

### `tenants` (new)

| Column                               | Type               | Notes                                          |
| ------------------------------------ | ------------------ | ---------------------------------------------- |
| id                                   | bigint PK          |                                                |
| name                                 | varchar(150)       | "Acme Pvt Ltd"                                 |
| slug                                 | varchar(60) unique | `acme` — used in URLs/logs later               |
| country_code                         | char(2)            | ISO 3166, e.g. `US`, `GB`, `IN`                |
| default_currency                     | char(3)            | ISO 4217, e.g. `USD`                           |
| timezone                             | varchar(64)        | e.g. `America/New_York`                        |
| status                               | varchar(20)        | `trial` / `active` / `suspended` / `cancelled` |
| trial_ends_at                        | timestamp null     | sign-up + 14 days                              |
| settings                             | jsonb default `{}` | per-tenant options (fiscal year start, etc.)   |
| created_at / updated_at / deleted_at | timestamps         | soft delete                                    |

### `users` (changed)

| Column         | Type                               | Notes                                                |
| -------------- | ---------------------------------- | ---------------------------------------------------- |
| tenant_id      | bigint FK → tenants, null, indexed | null only for super admins                           |
| is_super_admin | boolean default false              |                                                      |
| status         | varchar(20) default `active`       | `active` / `disabled` — disabled users cannot log in |
| last_login_at  | timestamp null                     |                                                      |

### `invitations` (new — F-08)

| Column      | Type           | Notes                                         |
| ----------- | -------------- | --------------------------------------------- |
| id          | bigint PK      |                                               |
| tenant_id   | FK → tenants   |                                               |
| email       | varchar        | unique per tenant while pending               |
| role        | varchar        | role to assign on accept                      |
| token_hash  | char(64)       | SHA-256 of token; raw token only in the email |
| invited_by  | FK → users     |                                               |
| expires_at  | timestamp      | 7 days                                        |
| accepted_at | timestamp null |                                               |

### Spatie permission tables (F-09)

`roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`
with `team_foreign_key = tenant_id`.

## Roles & starting permissions

| Role                 | Key permissions                                                   |
| -------------------- | ----------------------------------------------------------------- |
| Org Admin            | everything in the tenant, incl. users, roles, billing             |
| HR Admin             | employees, imports, cycles, bands, approve (HR step), all reports |
| Compensation Manager | bands, cycles, budgets, worksheets, reports                       |
| Department Manager   | own team's employees & worksheet, nominate promotions             |
| Finance Approver     | view budgets/proposals, approve (Finance step), reports           |
| Executive Viewer     | read-only dashboards & reports                                    |

Permissions are named `module.action`, e.g. `employees.view`, `employees.import`,
`users.invite`, `cycles.approve-hr`. Seeded by a `RolesAndPermissionsSeeder`.

## Code structure (F-06)

```
app/Domain/Tenancy/
    Models/Tenant.php
    Concerns/BelongsToTenant.php      # global scope + auto-fill tenant_id
    TenantContext.php                 # holds the current tenant for the request
    Http/Middleware/SetCurrentTenant.php
    Actions/RegisterTenant.php        # creates tenant + admin in a transaction
    Actions/InviteUser.php / AcceptInvitation.php
app/Domain/Employees/   (Phase 1)
app/Domain/Imports/     (Phase 1)
```

### How scoping works

1. `SetCurrentTenant` middleware (after `auth`) puts `auth()->user()->tenant` into `TenantContext`.
2. Models using `BelongsToTenant` get a global scope `where tenant_id = current` and
   `tenant_id` is filled automatically on create.
3. **No tenant in context → scoped queries return nothing** (fail closed, never "show all").
4. Queue jobs carry `tenant_id` and restore the context before running.
5. Super admins bypass the scope only through an explicit `TenantContext::runAs($tenant, fn)` call.

## Screens

- **Register**: + Company name, Country, Currency (auto-filled from country), Timezone (auto from browser).
- **Settings → Company**: edit company details (Org Admin only).
- **Settings → Users**: list users, invite by email with role, change role, disable user.
- **Accept invitation** page: set name + password → logged in.

## Tests (Pest)

- Sign-up creates tenant + Org Admin; rollback if either fails.
- User of tenant A cannot list/view/update tenant B records (for every tenant-owned model).
- No tenant context → scoped query returns zero rows.
- Disabled user cannot log in.
- Invitation: expired / reused / wrong-email tokens rejected; accept assigns the correct role.
- Each role can / cannot reach the right pages.

## Implementation notes

- **Users are not auto-scoped.** Logging in must load a user before the company is known, so `User`
  does not use `BelongsToTenant`; company screens always query `$tenant->users()` and check
  `tenant_id` explicitly (another company's user → 404).
- **Queue jobs carrying the tenant** (point 4 above) are deferred until the first queued job (imports, Phase 1).
- **Roles are global** (`roles.tenant_id = null`); only _assignments_ are per company. Defined in
  `app/Domain/Tenancy/Authorization/Roles.php` and created by a migration.
- **Super Admin panel (Filament)** at `/admin`: companies (suspend/activate, edit) and users
  (list across companies, enable/disable). Grant access with `php artisan app:super-admin you@example.com`.

## Out of scope (later)

Postgres RLS (Q-02), Filament super-admin panel (L-02), SSO, users in multiple tenants, billing plans.
