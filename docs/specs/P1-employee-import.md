# Spec: Phase 1 — Organization data & Employee Import (E-01 → E-06, I-01 → I-12)

Status: **Implemented** (2026-12-19). Decisions D1–D7 approved as written below. Code: `app/Domain/Imports`, `app/Domain/Employees`, `app/Domain/Organization`; sample file: `resources/samples/employees-sample.csv` (50 rows, 9 deliberate errors, 1 warning).

## Goal

An HR admin uploads their existing employee spreadsheet (CSV or Excel), maps its columns,
sees exactly what will change, fixes errors, and imports it. Re-importing the same file changes
nothing. Every later module (bands, cycles, promotions, AI) reads this data.

## Decisions (approved)

| #   | Decision                                                                                                                                       | Why                                                                                                     |
| --- | ---------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------- |
| D1  | **Employees are matched by `Employee ID`** (the ID from the customer's HR system) — a required column                                          | Names and emails change; HR IDs don't. Makes re-imports and later BambooHR/Workday sync idempotent.     |
| D2  | **Departments, locations, job families and levels are auto-created from the file** (default on, can be switched off; listed in the preview)    | First import usually _is_ the org setup. Saves HR hours of manual entry.                                |
| D3  | **Salary = annual base salary + currency**, stored **effective-dated**: a change closes the old record and opens a new one — never overwritten | Salary history is needed for reviews, audits and pay-equity.                                            |
| D4  | **No protected characteristics (gender, ethnicity, age…) in Phase 1**                                                                          | Needed only for pay-equity analysis (Phase 4) — added then with restricted access and privacy controls. |
| D5  | **Library: `spatie/simple-excel`** (streams CSV/XLSX row by row)                                                                               | Handles 2,000+ rows with low memory; much lighter than Laravel Excel.                                   |
| D6  | **Parsing, validation and commit run as background jobs** with a progress bar                                                                  | Large files never time out the browser.                                                                 |
| D7  | **No automatic "undo import" in this phase**                                                                                                   | Every change is recorded (batch → rows → salary records), so undo can be added later safely.            |

## Database (all tables have `tenant_id` and use `BelongsToTenant`)

### Organization

| Table          | Key columns                                                              |
| -------------- | ------------------------------------------------------------------------ |
| `locations`    | name, country_code, currency, timezone · unique (tenant, name)           |
| `departments`  | name, parent_id → departments · unique (tenant, name)                    |
| `job_families` | name · unique (tenant, name)                                             |
| `job_levels`   | code (e.g. `L3`), name, rank (int, for ordering) · unique (tenant, code) |

### `employees`

| Column                                                     | Type                | Notes                                         |
| ---------------------------------------------------------- | ------------------- | --------------------------------------------- |
| employee_code                                              | varchar(50)         | **HR system ID**, unique per tenant (D1)      |
| first_name, last_name                                      | varchar             | required                                      |
| email                                                      | varchar null        | unique per tenant when present                |
| job_title                                                  | varchar null        |                                               |
| department_id / location_id / job_family_id / job_level_id | FK null             |                                               |
| manager_id                                                 | FK → employees null | hierarchy; cycles rejected                    |
| employment_type                                            | varchar             | `full_time` / `part_time` / `contract`        |
| status                                                     | varchar             | `active` / `on_leave` / `terminated`          |
| hire_date                                                  | date                | required                                      |
| termination_date                                           | date null           |                                               |
| custom_fields                                              | jsonb               | unmapped columns the customer chooses to keep |
| source                                                     | varchar             | `manual` / `import` / `bamboohr` / `workday`  |
| timestamps, soft deletes                                   |                     |                                               |

### `employee_compensations` (effective-dated salary history, D3)

| Column          | Type              | Notes                                                                   |
| --------------- | ----------------- | ----------------------------------------------------------------------- |
| employee_id     | FK                |                                                                         |
| effective_from  | date              |                                                                         |
| effective_to    | date null         | null = current                                                          |
| base_salary     | **numeric(15,2)** | annual; never float                                                     |
| currency        | char(3)           |                                                                         |
| reason          | varchar           | `hire` / `import` / `merit` / `promotion` / `adjustment` / `correction` |
| import_batch_id | FK null           | which import created it                                                 |
| created_by      | FK users null     |                                                                         |

Postgres **exclusion constraint** guarantees no two salary periods of one employee overlap.

### Import pipeline

| Table             | Key columns                                                                                                                                                                                              |
| ----------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `import_batches`  | type (`employees`), source (`csv`/`xlsx`), status, original_filename, file_path, mapping jsonb, options jsonb, counts (total / valid / errors / created / updated / unchanged), created_by, committed_at |
| `import_rows`     | batch_id, row_number, raw jsonb, normalized jsonb, errors jsonb, warnings jsonb, action (`create`/`update`/`unchanged`/`skip`), changes jsonb (old → new), employee_id                                   |
| `import_mappings` | name, type, mapping jsonb — saved column mappings for next time                                                                                                                                          |

Batch status flow: `uploaded → mapped → validating → validated → committing → completed` (or `failed` / `cancelled`).

## Import columns

| Field                                       | Required | Accepted formats / rules                                                                                |
| ------------------------------------------- | -------- | ------------------------------------------------------------------------------------------------------- |
| Employee ID                                 | ✅       | unique within the file                                                                                  |
| First name, Last name                       | ✅       |                                                                                                         |
| Email                                       |          | valid email, unique                                                                                     |
| Job title                                   |          |                                                                                                         |
| Department, Location, Job family, Job level |          | matched by name/code; auto-created (D2)                                                                 |
| Manager Employee ID                         |          | must exist in file or database; no cycles                                                               |
| Employment type                             |          | full time / part-time / contractor … normalised                                                         |
| Status                                      |          | active / on leave / terminated … normalised                                                             |
| Hire date                                   | ✅       | `2024-03-15`, `15/03/2024`, `03/15/2024`, `15-Mar-2024`, Excel dates — date format chosen once per file |
| Termination date                            |          | after hire date                                                                                         |
| Base salary                                 |          | `120000`, `1,20,000.50`, `€85.000,00`, `$95k` → normalised decimal; > 0                                 |
| Currency                                    |          | ISO code; defaults to location or company currency                                                      |
| Salary effective date                       |          | defaults to the date chosen at import                                                                   |

## Import flow (screens)

1. **Upload** — drag & drop CSV/XLSX (max 10 MB), download template.
2. **Map columns** — headers auto-matched ("Emp ID", "Employee Number" → Employee ID…); pick a saved mapping; choose date format & salary effective date; toggle auto-create.
3. **Preview (dry run)** — totals: _X new · Y updated · Z unchanged · N errors_; error list per row; for updates a diff (e.g. salary 90,000 → 95,000); new departments/locations to be created.
4. **Import** — only valid rows are committed, in one DB transaction; progress bar.
5. **Result** — summary + **download error report** (original rows + an "Errors" column) to fix and re-upload.

## Other screens

- **Employees** list — search, filters (department, location, level, status); salary column only with `salaries.view`.
- **Employee detail** — profile, manager, direct reports, salary history.
- **Imports** history — who imported what, when, results.
- **Organization** — simple lists of departments, locations, job families, job levels (rename / edit).

## Permissions (already defined)

`employees.view`, `employees.manage`, `employees.import`, `salaries.view`.

## Tests

- Messy real-world files: mixed date formats, Indian/European number formats, blank lines, BOM, duplicate IDs.
- Idempotency: importing the same file twice → second run all "unchanged".
- Salary change → previous record closed, new one opened; history never overwritten.
- Manager hierarchy: forward references, missing manager, cycles.
- 2,000-row file performance budget.
- Tenant isolation for every new table; import of company A never touches company B.
- Permissions: only `employees.import` can import; salaries hidden without `salaries.view`.

## Build order

1. Org + employee + compensation tables, models, factories, isolation tests.
2. Import pipeline backend (parse → normalise → validate → preview → commit) + tests with messy fixtures.
3. Import wizard UI + error report.
4. Employees list/detail, imports history, organization lists.
