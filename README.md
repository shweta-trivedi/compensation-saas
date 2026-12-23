# Compensation SaaS

**AI Compensation & Promotion Intelligence for mid-market companies.**
A smarter, simpler way to manage employee pay, promotions, budgets and approvals.

Companies load their employees, set salary ranges and a raise budget, try budget scenarios,
and run a yearly pay review in which each manager plans raises for their own team. Proposals go
through approvals (first approver → Finance → HR), and closing the review writes the new
salaries to each employee's pay history. Everything is recorded.

- **What it does, by role:** [docs/FEATURES.md](docs/FEATURES.md)
- **Manual test checklist:** [docs/TESTER-CHECKLIST.md](docs/TESTER-CHECKLIST.md)
- **Step-by-step local test guide:** [docs/TESTING.md](docs/TESTING.md)
- **Roadmap:** [docs/ROADMAP.md](docs/ROADMAP.md) · **Specs:** [docs/specs/](docs/specs/)
- **Going live (security checklist):** [docs/DEPLOYMENT-SECURITY.md](docs/DEPLOYMENT-SECURITY.md)

---

## Features (built)

| Area              | Highlights                                                                                                            |
| ----------------- | --------------------------------------------------------------------------------------------------------------------- |
| Accounts          | Company sign-up with a 14-day trial, email verification, two-factor sign-in and passkeys, invitations, six roles      |
| Employees         | Excel/CSV import with preview and row-by-row checks, organization structure, employee profile and pay history         |
| Pay structure     | Salary bands per grade and country, compa-ratio and position in range, exchange rates, rating scale with aliases      |
| Review cycles     | Eligibility and proration, merit grid (heat map), budgets per manager with roll-up, launch / refresh / close, history |
| Budget scenarios  | Compare 5% / 7% / 10%, rating-based or grid-based rounds with promotions, against the budget; turn one into the grid  |
| Manager worksheet | Own team only, one-click guidelines, live budget bars, policy checks, Excel download and upload                       |
| Approvals         | Per-person chain: named approvers → Finance → HR, bulk approve, send back with a reason                               |
| Global            | Any currency; number and date format per company (US, UK, Canada, Australia, India)                                   |
| Super Admin       | Separate back office at `/admin` for the platform owner                                                               |

**Coming next:** promotions with budget impact, AI pay explanations, AI promotion readiness,
Workday / BambooHR import formats, pay-equity reports.

## Roles

| Role                 | In one line                                                      |
| -------------------- | ---------------------------------------------------------------- |
| Company Admin        | Everything, including users and company settings                 |
| HR Admin             | Employees, pay rules, review cycles, final approval              |
| Compensation Manager | Pay rules, review cycles, budgets and scenarios                  |
| Department Manager   | Plans raises for their own team; approves when named as approver |
| Finance Approver     | Sees pay and budgets; gives the Finance approval                 |
| Executive Viewer     | Progress and budget totals only                                  |

The full permission table is in [docs/FEATURES.md](docs/FEATURES.md#2-roles).

---

## Tech stack

- **Backend:** PHP 8.4, Laravel 13, Filament 5 (Super Admin panel), spatie/laravel-permission
  (teams mode for per-company roles), Brick\Math for exact money arithmetic
- **Frontend:** Vue 3 + TypeScript, Inertia v3, Tailwind CSS v4, Wayfinder (typed routes)
- **Database:** PostgreSQL 17
- **Quality:** PHPUnit, PHPStan (level 7), Laravel Pint, Vue type checks, lint and format checks

## Getting started (local)

### Requirements

- PHP 8.4 with the `pdo_pgsql`, `gd`, `intl`, `zip` and `bcmath` extensions
- Composer 2
- Node.js 20 or newer, with npm
- PostgreSQL 17

### Setup

```bash
git clone https://github.com/shweta-trivedi/compensation-saas.git
cd compensation-saas

cp .env.example .env          # then set DB_PASSWORD (and DB_* if different)
composer run setup            # composer install, app key, migrations, npm install, build
```

Create the database and user first if they don't exist (names from `.env.example`):

```sql
CREATE ROLE compensation_app LOGIN PASSWORD 'choose-a-password';
CREATE DATABASE compensation_saas OWNER compensation_app;
```

### Run

```bash
composer run dev              # starts the development processes (web server, queue, Vite)
```

Or separately:

```bash
php artisan serve             # http://127.0.0.1:8000
php artisan queue:listen      # imports run in the background
npm run dev                   # or `npm run build` once
```

Emails are written to `storage/logs/laravel.log` (`MAIL_MAILER=log`), including verification
and invitation links.

### Demo data

```bash
php artisan app:demo-data     # local environment only; safe to run again
```

This loads into company 1:

- 39 sample employees and 19 salary bands
- exchange rates and the rating scale
- a launched review cycle, "Demo review 2027", with three budget scenarios
- one login per role, all with the password `Test@12345`:

| Role                 | Email                                                       |
| -------------------- | ----------------------------------------------------------- |
| Company Admin        | `admin@acme-demo.com`                                       |
| HR Admin             | `hr@acme-demo.com`                                          |
| Compensation Manager | `comp@acme-demo.com`                                        |
| Department Manager   | `rohan.gupta@acme-demo.com`, `james.whitaker@acme-demo.com` |
| First approver       | `kavya.reddy@acme-demo.com`                                 |
| Finance Approver     | `finance@acme-demo.com`                                     |
| Executive Viewer     | `exec@acme-demo.com`                                        |

These are local test accounts only. Never run the demo command in production.

---

## Checks

```bash
php artisan test                                  # feature and unit tests
vendor/bin/phpstan analyse --memory-limit=2G      # static analysis, level 7
vendor/bin/pint                                   # PHP code style
npm run check:fix                                 # front-end lint and format
npm run types:check                               # Vue / TypeScript types
npm run build                                     # production build
```

Calculation tests (raises, proration, lump sums, budgets, scenarios) use expected values worked
out by hand and written in each test's comments.

## Project layout

```
app/Domain/            Business logic, grouped by area
  Tenancy/             Companies, roles, locale, invitations
  Employees/           Employee records, pay history, ratings
  Imports/             Spreadsheet import pipeline
  Organization/        Departments, locations, grades
  Compensation/        Bands, rates, review cycles, worksheet, approvals, scenarios
app/Http/Controllers/  Thin controllers per screen
resources/js/pages/    Inertia pages (Vue)
resources/js/components/  Shared UI, top navigation, simulator, charts
resources/samples/     Sample employee and salary band files
database/migrations/   Schema (PostgreSQL)
tests/Feature/         Feature tests per area
docs/                  Features, roadmap, specs, testing guides
```

## Security notes

- Every company's data is isolated twice: by a company filter on each model, and by PostgreSQL
  row-level security on every company table (app/Domain/Tenancy/RowLevelSecurity.php). Both are
  tested. The app's database user must not be a superuser or have BYPASSRLS.
- Never commit `.env` or any secrets.
- Salaries are only shown to roles with pay access; managers see pay only for their own team,
  inside the worksheet.
- Salaries are stored as plain numbers today; protection comes from access control. Before going
  live, switch on HTTPS and encrypted database storage: see
  [docs/DEPLOYMENT-SECURITY.md](docs/DEPLOYMENT-SECURITY.md). Field-level salary encryption is on
  the roadmap (Q-03).
