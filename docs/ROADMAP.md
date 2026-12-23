# AI Compensation & Promotion SaaS — Roadmap & Task Plan

AI Compensation & Promotion SaaS for mid-sized companies (100–2,000 employees).
Source documents: `../AI Compensation & Promotion SaaS — Project Proposal.pdf` and
`../AI_Compensation_SaaS_Claude_Code_Project_Plan (2).xlsx`.

**Key change from the original plan:** employee **import** now comes right after the foundation
(Phase 1), ahead of compensation. Every later module needs employee data, and pilots can't start
without it. CSV/XLSX import, BambooHR and Workday all feed **one shared import pipeline**, so adding
integrations later won't require a rewrite.

---

## Stack (decided)

| Layer                   | Choice                                                                                        |
| ----------------------- | --------------------------------------------------------------------------------------------- |
| Backend                 | Laravel 13 (PHP 8.4), modular monolith                                                        |
| Frontend                | Vue 3 + Inertia.js + TypeScript + Tailwind (official Laravel Vue starter kit)                 |
| Auth                    | Laravel Fortify (login, register, reset, email verification, 2FA)                             |
| Database                | PostgreSQL 17 (NUMERIC money, JSONB, RLS later, pgvector later)                               |
| Queue / cache           | Redis + Horizon (database driver until Redis is installed)                                    |
| Money maths             | `brick/money` + `NUMERIC(15,2)`, never floats                                                 |
| Tenancy                 | Single database, `tenant_id` on every tenant table + global scope (+ Postgres RLS in Phase 6) |
| Roles                   | `spatie/laravel-permission` with teams = tenant                                               |
| Audit                   | `spatie/laravel-activitylog`                                                                  |
| Import/Export           | `maatwebsite/excel` / `spatie/simple-excel`                                                   |
| PDF                     | `spatie/laravel-pdf`                                                                          |
| AI                      | Prism PHP (provider-agnostic), structured outputs, tool calling                               |
| Billing                 | Laravel Cashier (Paddle — merchant of record, handles VAT/sales tax)                          |
| Super-admin back office | Filament                                                                                      |
| Tests                   | Pest                                                                                          |

---

## Timeline overview (solo full-time, ~26 weeks)

| Phase                                  | Weeks          | Outcome                                                       |
| -------------------------------------- | -------------- | ------------------------------------------------------------- |
| 0. Foundation                          | 1–2            | Laravel + Postgres + auth + tenancy + roles + audit           |
| 1. Org structure & **Employee Import** | 3–6            | Customers can load their workforce data                       |
| 2. Compensation engine                 | 7–12           | Bands, cycles, worksheets, approvals, budget simulator        |
| 3. Promotion management                | 12–14          | Nominations → approvals → salary impact                       |
| 4. AI intelligence                     | 15–17          | Explainable recommendations, evidence summaries, HR Q&A       |
| 5. HRMS integrations                   | 18–20          | BambooHR beta → Workday prototype (plug into import pipeline) |
| 6. QA, security, performance           | 20–23          | Isolation tests, pen test, backups                            |
| 7. Pilot & launch                      | 23–26          | 3–5 pilots, billing, legal, launch                            |
| ∥ Customer discovery                   | 1–6 (parallel) | 20–30 HR interviews, pilot commitments                        |

---

## Phase 0 — Foundation (Weeks 1–2)

| ID   | Task                                                                                                                                | Est. h | Status                                  |
| ---- | ----------------------------------------------------------------------------------------------------------------------------------- | ------ | --------------------------------------- |
| F-01 | Install Laravel 13 Vue starter kit (Inertia, TS, Tailwind)                                                                          | 2      | ✅ Done                                 |
| F-02 | Auth flow: login, register, logout, forgot/reset password, email verification, 2FA                                                  | 2      | ✅ Done (Fortify)                       |
| F-03 | PostgreSQL 17 local setup, `.env` → `pgsql`, run migrations                                                                         | 2      | ✅ Done                                 |
| F-04 | Git repo, `.gitignore`, branch strategy, GitHub remote, CI (Pint + PHPStan + Pest)                                                  | 4      | ◐ Repo + GitHub done; CI needs Postgres |
| F-05 | Install Redis (or Memurai on Windows) + Horizon; queue/cache on Redis                                                               | 4      | ☐                                       |
| F-06 | Module folder structure: `app/Domain/{Tenancy,Employees,Imports,Compensation,Promotion,AI,Integrations,Billing}`                    | 4      | ◐ Tenancy module done                   |
| F-07 | **Tenancy:** `tenants` table, `tenant_id` + `BelongsToTenant` trait + global scope, current-tenant resolver middleware              | 16     | ✅ Done                                 |
| F-08 | Registration creates tenant (company) + first Org Admin user; invite users by email                                                 | 8      | ✅ Done                                 |
| F-09 | Roles & permissions (Super Admin, Org Admin, HR Admin, Comp Manager, Dept Manager, Finance Approver, Exec Viewer) with spatie teams | 12     | ✅ Done                                 |
| F-10 | Enforce 2FA for admin roles; session timeout; password policy                                                                       | 4      | ☐                                       |
| F-11 | Audit log on all sensitive models (salary, approvals, role changes)                                                                 | 8      | ☐                                       |
| F-12 | Tenant-isolation test suite (every model: tenant A can never read tenant B)                                                         | 8      | ◐ Started (invitations)                 |
| F-13 | Base layout: sidebar nav per role, tenant switcher for Super Admin                                                                  | 6      | ◐ Role-based nav done                   |

**Exit criteria:** a new company can register, invite users with roles, and isolation tests pass.

---

## Phase 1 — Organization & Employee Import (Weeks 3–6) ⭐ first business feature

### 1A. Organization master data

| ID   | Task                                                                                                             | Est. h | Status |
| ---- | ---------------------------------------------------------------------------------------------------------------- | ------ | ------ |
| E-01 | Locations (country, currency, timezone)                                                                          | 4      | ◐      |
| E-02 | Departments (tree, head of dept)                                                                                 | 6      | ◐      |
| E-03 | Job families, job levels/grades                                                                                  | 6      | ◐      |
| E-04 | Employees: profile, external_id, manager_id (hierarchy), status, hire date, location, dept, level                | 12     | ✅     |
| E-05 | **Effective-dated** salary records (`employee_compensations`: base, currency, effective_from/to, reason, source) | 10     | ✅     |
| E-06 | Employee list/detail screens with filters, permission-aware salary visibility                                    | 12     | ✅     |

### 1B. Import pipeline (shared by CSV, XLSX, BambooHR, Workday)

```
Upload / Sync → import_batches → import_rows (staging, raw JSONB)
   → column mapping → normalise → validate → preview (dry run)
   → user confirms → commit in DB transaction (upsert by external_id)
   → error report + audit trail
```

| ID   | Task                                                                                                                                                                  | Est. h | Status |
| ---- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------ | ------ |
| I-01 | Schema: `import_batches` (source, status, counts, file, mapping_id, created_by), `import_rows` (raw JSONB, normalized JSONB, errors JSONB, action create/update/skip) | 6      | ✅     |
| I-02 | Upload CSV/XLSX → store file (S3/local) → queued job parses into `import_rows` (chunked, handles 5k+ rows)                                                            | 8      | ✅     |
| I-03 | Column mapping UI: auto-match headers, save mapping templates per tenant                                                                                              | 10     | ◐      |
| I-04 | Normalisers: dates (multiple formats), currency codes, decimal salaries (`1,20,000.50`, `120000`), status, trim/case                                                  | 6      | ✅     |
| I-05 | Validators: required fields, unique external_id/email, valid manager reference, dept/level exists (or auto-create option), currency valid, salary > 0                 | 8      | ✅     |
| I-06 | Dry-run preview: X to create, Y to update, Z errors; diff view for updates (old → new salary)                                                                         | 10     | ✅     |
| I-07 | Commit: idempotent upsert by `external_id`, resolve manager hierarchy in second pass, write effective-dated salary history, all in one transaction                    | 10     | ✅     |
| I-08 | Error report download (original row + error column) as XLSX                                                                                                           | 4      | ✅     |
| I-09 | Import history screen, progress bar (polling), rollback of a batch (soft)                                                                                             | 6      | ◐      |
| I-10 | Downloadable template file with sample data + field guide                                                                                                             | 2      | ✅     |
| I-11 | `ImportSource` interface (`CsvSource`, `XlsxSource`, later `BambooHrSource`, `WorkdaySource`)                                                                         | 4      | ◐      |
| I-12 | Pest tests: messy real-world files, 2,000-row performance, cross-tenant safety                                                                                        | 8      | ◐      |

**Notes (done 2026-12-19):** E-01–E-03 are read-only lists filled by imports (no edit screens or department tree UI yet). I-03 remembers the last mapping (no named templates). I-09 has history and polling progress, but no rollback (decision D7). I-11: one shared pipeline (`SpreadsheetFile` → planner → committer); the `ImportSource` interface comes with BambooHR. I-12: messy-file, cross-tenant and permission tests are written; 2,000 rows measured at ~5 s to check and ~10 s to import (local).

**Exit criteria:** an HR admin uploads a real 2,000-row spreadsheet, fixes errors from the report,
re-uploads, and sees correct employees, hierarchy and salary history. Re-running the same file changes nothing.

---

## Phase 1.5 — Complete employee profile ✅ (2026-12-19)

Spec: [specs/P1.5-employee-profile.md](specs/P1.5-employee-profile.md). Added after reviewing an existing compensation tool: the data salary-review plans filter on and calculate with.

| ID   | Task                                                                                            | Status |
| ---- | ----------------------------------------------------------------------------------------------- | ------ |
| E-07 | Grade (separate from level), business unit, division, cost center (auto-created reference data) | ✅     |
| E-08 | Sub-function, employee group, employee role, country, city, role start date (tenure in role)    | ✅     |
| E-09 | Gender, visible only with `employees.view-sensitive` (Org Admin, HR Admin) — for pay equity     | ✅     |
| E-10 | Approvers 1–3 (employee references)                                                             | ✅     |
| E-11 | Variable pay target % on the effective-dated pay record                                         | ✅     |
| E-12 | Allowances as effective-dated pay components; total fixed pay                                   | ✅     |
| E-13 | Performance ratings per period                                                                  | ✅     |
| E-14 | Custom fields from any extra column                                                             | ✅     |

---

## Phase 2 — Compensation Engine (Weeks 7–12)

| ID   | Task                                                                                                     | Est. h | Status  |
| ---- | -------------------------------------------------------------------------------------------------------- | ------ | ------- |
| C-01 | Salary bands per grade × country (+ optional job family; min/mid/max, currency), versioned by date       | 10     | ✅ Done |
| C-02 | Compa-ratio & band penetration calculations (decimal-safe service + tests)                               | 8      | ✅ Done |
| C-03 | Currency conversion table (manual rates first)                                                           | 4      | ✅ Done |
| C-04 | Compensation cycles: create, eligibility rules (hire-date cutoff, status), open/close                    | 12     | ✅ Done |
| C-05 | Merit matrix (performance rating × compa-ratio → % guideline)                                            | 8      | ✅ Done |
| C-06 | Budgets: overall → department → manager allocation                                                       | 10     | ✅ Done |
| C-07 | Manager worksheet (spreadsheet-like grid: % or fixed increase, bonus, one-time award, live budget meter) | 24     | ✅ Done |
| C-08 | Policy checks: above band max, over budget, outside guideline → justification required                   | 6      | ✅ Done |
| C-09 | Approval workflow engine (configurable steps: Manager → HR → Finance), reusable for promotions           | 16     | ✅ Done |
| C-10 | Budget scenario simulator ("what if 7% across Engineering?")                                             | 12     | ✅      |
| C-11 | Off-cycle adjustments                                                                                    | 6      | ☐       |
| C-12 | On cycle close: write approved changes to salary history (effective date)                                | 6      | ✅ Done |
| C-13 | Compensation letters (templates + PDF, bulk generate)                                                    | 10     | ☐       |
| C-14 | Reports & exports: increase distribution, budget utilisation, band penetration (Excel/CSV/PDF)           | 12     | ☐       |
| C-15 | Calculation test suite with independently verified expected values                                       | 10     | ✅      |

---

## Phase 3 — Promotion Management (Weeks 12–14)

| ID   | Task                                                                                | Est. h | Status |
| ---- | ----------------------------------------------------------------------------------- | ------ | ------ |
| P-01 | Career framework: level progression paths, criteria per level                       | 8      | ☐      |
| P-02 | Eligibility rules (tenure, time-in-level, rating) — separate from readiness         | 6      | ☐      |
| P-03 | Nomination form: evidence items (achievements, competencies, attachments)           | 10     | ☐      |
| P-04 | Readiness checklist per criteria                                                    | 6      | ☐      |
| P-05 | Proposed new level + salary (auto-suggest band minimum/compa target), budget impact | 8      | ☐      |
| P-06 | Approval workflow (reuse C-09): Manager → HR → Finance                              | 6      | ☐      |
| P-07 | Promotion letters, history, analytics                                               | 12     | ☐      |

---

## Phase 4 — AI Intelligence (Weeks 15–17)

Principle: **PHP computes the numbers, AI explains them.** The AI never invents salary figures.
Protected characteristics (gender, age, ethnicity, etc.) are never sent to the model for individual decisions.

| ID   | Task                                                                                                                      | Est. h | Status |
| ---- | ------------------------------------------------------------------------------------------------------------------------- | ------ | ------ |
| A-01 | AI gateway (Prism PHP): provider config, structured output schemas, retries, timeouts, queued calls                       | 10     | ☐      |
| A-02 | Prompt registry with versions; `ai_runs` log (prompt version, model, input hash, output, tokens, cost, user)              | 8      | ☐      |
| A-03 | Per-tenant usage quotas & cost tracking                                                                                   | 4      | ☐      |
| A-04 | Salary recommendation explanation (inputs: band, compa-ratio, rating, guideline, budget → range + reasons + policy flags) | 12     | ☐      |
| A-05 | Promotion evidence summary + missing-evidence flags vs criteria                                                           | 12     | ☐      |
| A-06 | Pay equity: statistical gap analysis in SQL/PHP, AI writes narrative for human review                                     | 14     | ☐      |
| A-07 | HR assistant via **tool calling** on fixed, tenant-scoped functions (no free text-to-SQL)                                 | 16     | ☐      |
| A-08 | Human review UI: accept / edit / reject, every action audited                                                             | 6      | ☐      |
| A-09 | Fairness & regression evals on sample datasets                                                                            | 8      | ☐      |

---

## Phase 5 — HRMS Integrations (Weeks 18–20)

| ID   | Task                                                                                        | Est. h | Status |
| ---- | ------------------------------------------------------------------------------------------- | ------ | ------ |
| H-01 | Encrypted per-tenant credential storage, connection test                                    | 6      | ☐      |
| H-02 | `BambooHrSource` → import pipeline (employees, depts, jobs, compensation), field mapping    | 20     | ☐      |
| H-03 | Scheduled sync, retries, sync log, reconciliation report (differences, not blind overwrite) | 12     | ☐      |
| H-04 | Workday API discovery with a test tenant; `WorkdaySource` read-only prototype               | 32     | ☐      |
| H-05 | Write-back design (approved changes → HRMS), behind per-tenant opt-in                       | 8      | ☐      |

---

## Phase 6 — QA, Security & Performance (Weeks 20–23)

| ID   | Task                                                                                                                                                                                                                                               | Est. h | Status     |
| ---- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------ | ---------- |
| Q-01 | Feature/browser test coverage for all critical flows                                                                                                                                                                                               | 32     | ☐          |
| Q-02 | Postgres Row-Level Security as second isolation layer (24 company tables; app/Domain/Tenancy/RowLevelSecurity.php)                                                                                                                                 | 10     | ✅         |
| Q-03 | Field-level encryption of salary columns (Laravel `encrypted` cast); deferred until a customer asks. Totals, sorting and filtering move from SQL to PHP; key in a secrets vault, rotation via `APP_PREVIOUS_KEYS`. See docs/DEPLOYMENT-SECURITY.md | 24–40  | ☐ Deferred |
| Q-08 | Encryption in transit and at rest: HTTPS, `DB_SSLMODE=require`, managed Postgres with encrypted storage and backups (launch checklist: docs/DEPLOYMENT-SECURITY.md)                                                                                | 4      | ☐          |
| Q-04 | Load test (2,000-employee tenant, 50 concurrent managers); query optimisation                                                                                                                                                                      | 16     | ☐          |
| Q-05 | Backups, restore drill, monitoring/alerting (Sentry/Nightwatch)                                                                                                                                                                                    | 12     | ☐          |
| Q-06 | Data retention & deletion (GDPR), data export per tenant                                                                                                                                                                                           | 8      | ☐          |
| Q-07 | External security review + fixes                                                                                                                                                                                                                   | 32     | ☐          |

---

## Phase 7 — Pilot & Launch (Weeks 23–26)

| ID   | Task                                                                                          | Est. h | Status                                |
| ---- | --------------------------------------------------------------------------------------------- | ------ | ------------------------------------- |
| L-01 | Billing: Cashier + Paddle, plans (Starter/Professional/Business), trial, seat/employee limits | 16     | ☐                                     |
| L-02 | Filament super-admin panel: tenants, plans, usage, impersonation (audited)                    | 12     | ◐ Basic panel done (companies, users) |
| L-03 | Production hosting (Laravel Cloud or Forge + AWS, EU region option), CI/CD deploy             | 12     | ☐                                     |
| L-04 | Legal: Terms, Privacy Policy, DPA, sub-processor list                                         | —      | ☐                                     |
| L-05 | Onboarding wizard (company → structure → import → bands)                                      | 12     | ☐                                     |
| L-06 | Pilot onboarding (3–5 companies), run sample cycle, feedback fixes                            | 48     | ☐                                     |
| L-07 | Landing page, docs/help centre, support process                                               | 16     | ☐                                     |

---

## Parallel track — Customer discovery (Weeks 1–6)

- [ ] Interview 20–30 HR / Comp & Ben leaders (US, UK, AU, EU)
- [ ] Collect 3+ real (anonymised) salary spreadsheets → drive the import design (Phase 1)
- [ ] Clickable demo after Phase 1 import works
- [ ] Secure 3–5 pilot commitments before starting Phase 5 integrations

---

## Development rules (from proposal)

1. Written spec per module before coding.
2. DB design reviewed before migrations.
3. Money = `NUMERIC` + `brick/money`. No floats, ever.
4. Every controller action authorised via Policies.
5. Every business rule has a Pest test.
6. Every AI output logged and explainable.
7. Every tenant table has `tenant_id` + isolation test.
8. Commit small and often.
