# Spec: Phase 2 — Compensation Engine (C-01 → C-15)

Status: **Part A implemented** (2026-12-21) · Parts B–C **implemented** · Part D (simulator, off-cycle, letters, reports): later

Phase 2 is built in four parts so each one can be used and checked before the next:

| Part                  | Tasks                                                               | What you get                                                                        |
| --------------------- | ------------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| **A. Pay structure**  | C-01 bands, C-02 compa-ratio, C-03 exchange rates                   | Salary bands per grade × country, every employee's position in their band           |
| B. Review cycle setup | C-04 cycles & eligibility, C-05 merit grid, C-06 budgets            | A salary review plan with who is in it, the guideline grid and the budget           |
| C. Manager worksheet  | C-07 worksheet, C-08 policy checks, C-09 approvals, C-12 write-back | Managers enter increases, HR/Finance approve, approved pay goes into salary history |
| D. Extras             | C-10 simulator, C-11 off-cycle, C-13 letters, C-14 reports          | What-if budgets, ad-hoc changes, letters, reports                                   |

C-15 (verified calculation tests) is part of every part, not a separate step.

---

## Part A — Pay structure (implemented)

### Salary bands (C-01)

A band is the pay range for a **grade in a country**, optionally narrowed to a **job family**
(e.g. Engineering pays more than Support at the same grade).

| Column              | Notes                                                                                                                               |
| ------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| grade               | Required. From the Grades list (Phase 1.5).                                                                                         |
| country             | Required. ISO code (IN, US, GB…).                                                                                                   |
| job family          | Optional. A band with a family beats a band without one.                                                                            |
| currency            | The band's currency (usually the country's currency).                                                                               |
| min / mid / max     | Annual base salary. `min ≤ mid ≤ max`, all > 0.                                                                                     |
| effective from / to | Versioned: a new version of the same band closes the previous one the day before. Periods never overlap (enforced by the database). |

- Screen **Compensation → Salary bands**: list with filters, add / edit / delete, and **upload a CSV**
  (`Grade, Country, Job Family, Currency, Min, Mid, Max, Effective From`). The upload is checked
  first; nothing is saved if any row has an error.
- Permissions: view with `salaries.view`, change with `bands.manage`.

### Which band applies to an employee

1. Grade = the employee's grade.
2. Country = the employee's country, otherwise their location's country.
3. Prefer the band with the employee's job family; otherwise the band with no family.
4. The version in effect today.

If no band matches, the employee shows **"No band"** with the reason (no grade, no country,
no band for G5 in IN).

### Compa-ratio and band position (C-02)

All maths uses exact decimals (no floating point).

- **Compa-ratio** = base salary ÷ band mid, shown to 2 decimals (0.95) and as a % (95%).
- **Range penetration** = (base − min) ÷ (max − min), as a % (can be below 0% or above 100%).
- **Position**: Below range · Q1 (min–25%) · Q2 (25–50%) · Q3 (50–75%) · Q4 (75%–max) · Above range.
  Quartiles split the min–max range into four equal parts.
- If the salary currency differs from the band currency, the salary is converted first (C-03).

Shown on the employee page (band, compa-ratio, penetration, position, and a min–mid–max bar) and as a
compa-ratio column on the Employees list. Only for users with `salaries.view`. Filtering the list by
position (e.g. "below range") is left for the reports phase, because it needs the calculation in SQL.

### Exchange rates (C-03)

- Manual rates per currency: "1 GBP = 107.25 INR", always against the **company's default
  currency**, with an effective date (the latest rate on or before today is used).
- Converting A → B goes through the company currency: `amount × rate(A) ÷ rate(B)`.
- Missing rate → compa-ratio not shown, with the reason "No exchange rate for GBP".
- Screen **Compensation → Exchange rates**; changes need `bands.manage`.

---

## Decisions (agreed 2026-12-21)

| #     | Topic                    | Decision                                                                                                                                                                                                                                                                |
| ----- | ------------------------ | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| P2-D1 | Review cycle             | One cycle = one plan with an effective date, a rating period and eligibility rules (active, hired on or before a cut-off, optional country / grade / department / business unit filters). One open cycle per employee. Optional proration.                              |
| P2-D2 | Merit grid               | HR keeps one **rating scale** (ordered labels, each with aliases that match imported text). Grid rows = scale, columns = band position (below, Q1–Q4, above); cell = guideline % with an allowed min–max. One grid per cycle.                                           |
| P2-D3 | What managers can give   | Merit increase (% or amount), promotion increase (with new grade), market adjustment. Optional per cycle: the part of a merit increase that would take pay above band max is paid as a one-time lump sum. No bonus (variable pay phase).                                |
| P2-D4 | Budget                   | Two pools in company currency: **merit** (merit incl. any lump sum) and **promotion & adjustment**. Each pool = % of eligible base. A manager plans for **direct reports only**; senior managers see roll-ups. HR can override a manager's amount. Overspend = warning. |
| P2-D5 | Approvals                | Per employee: Manager submits → Approver 1 → 2 → 3 (snapshotted at launch, empty levels skipped) → optional Finance → HR final. Any approver can edit or send back to the manager. "Approve all" for convenience.                                                       |
| P2-D6 | Policy checks            | Outside the grid min–max, above band max, or manager over budget → a comment is required to submit. Decreases are not allowed.                                                                                                                                          |
| P2-D7 | Close                    | Approved rows become salary records on the effective date (reason merit / promotion / adjustment); promotions also change the grade. A closed cycle is read-only; every change is kept in a history log.                                                                |
| P2-D8 | Excel round-trip         | HR and managers can download their worksheet, edit and upload it back, with the same checks as typing in the worksheet.                                                                                                                                                 |
| P2-D9 | Managers seeing salaries | Without `salaries.view`, a manager sees salaries **only for their own team, only inside an open cycle**.                                                                                                                                                                |

### Who is the manager?

A login is matched to an employee record by **email** (same company, case ignored). That employee's direct reports
(`manager_id`) are the manager's worksheet; their approver slots (`approver_1..3_id`) decide what they approve. The
manager and approvers are snapshotted when the cycle is launched, so later imports don't move rows mid-cycle.

---

## Part B — Review cycle setup (C-04, C-05, C-06) (implemented)

### Rating scale

`performance_ratings`: label, sort order (1 = top), aliases. An imported rating matches a scale entry when its text equals
the label or an alias (case and spaces ignored). Screen: **Compensation → Rating scale**.

### Cycle lifecycle

`draft` → (Launch) → `open` → (Close) → `closed`. Settings and the grid can be edited in draft and open; budget % can be
changed while open. Launch requires a grid with at least one guideline. Someone already in another open cycle is added
as not eligible ("In another open cycle").

### Eligibility (at launch, and on "Refresh participants" while open)

An employee in the cycle's filters is a participant. They are **eligible** unless:

| Reason                  | Rule                            |
| ----------------------- | ------------------------------- |
| Not active              | status ≠ active                 |
| Hired after the cut-off | hire_date > cut-off             |
| No salary               | no current salary record        |
| In another open cycle   | already a participant elsewhere |

Missing rating or band does not exclude the employee; the grid simply cannot suggest an increase.

Snapshot per participant: manager, approvers, grade, country, salary + currency, rate to company currency, band
min/mid/max, compa-ratio, position, rating, proration factor. "Refresh" updates snapshots only for rows nobody has
touched yet, adds newly eligible people and removes untouched rows that are no longer in scope.

### Proration

If on: factor = days from max(hire date, proration start) to the effective date ÷ days from proration start to the
effective date, capped at 1, 4 decimals. The grid guideline, min and max are multiplied by the factor for that person.

### Merit grid

Cells: rating × position → guideline %, min %, max % (min ≤ guideline ≤ max, 0–100).

### Budget

Per pool: budget = Σ eligible base salary in company currency × pool %, rounded to 2 decimals per manager.
Per manager (snapshot manager of eligible participants): computed amount, or HR's override. Roll-up = own + every
manager below them in the reporting tree. Participants with no manager are planned by HR ("No manager").

---

## Part C — Worksheet, checks, approvals, close (C-07, C-08, C-09, C-12) (implemented)

### Who sees and edits a row

| Person                               | Sees                             | Edits                                                                                     |
| ------------------------------------ | -------------------------------- | ----------------------------------------------------------------------------------------- |
| Manager (`worksheets.edit-own-team`) | Their direct reports (snapshot)  | While not started / draft (incl. sent back)                                               |
| Approver 1–3 (snapshot)              | Rows waiting at their step       | Those rows, while at their step                                                           |
| Finance (`cycles.approve-finance`)   | Rows waiting at the Finance step | Those rows                                                                                |
| HR (`cycles.approve-hr`)             | Everything                       | Rows at the HR step; can approve any step on behalf of an approver without a login        |
| HR / Comp (`cycles.manage`)          | Everything                       | Any row before it is approved (also plans "No manager" rows); can send back approved rows |

Salary figures in the worksheet are shown on these grounds alone (P2-D9), without `salaries.view`.

### Recommendation (employee's currency)

- Merit: enter **% or amount**; the other is worked out (amount = base × % ÷ 100, 2 decimals; % = amount ÷ base × 100, 3 decimals).
- Lump sum (cycle option): room = max(0, band max − base); merit above the room is paid once → `lump_sum_amount`. `merit_amount` is the whole merit award (base part + lump sum).
- Promotion: amount plus a **new grade** (required when an amount is given; must differ from the current grade).
- Market adjustment: amount.
- New salary = base + (merit − lump sum) + promotion + adjustment. No negative amounts.

### Policy checks (C-08) — a comment is required to submit when any is raised

| Flag              | When                                                                      |
| ----------------- | ------------------------------------------------------------------------- |
| Outside guideline | merit % below the grid min or above the grid max (prorated)               |
| Above band max    | new salary above the band max (the new grade's band when promoted)        |
| Over budget       | at submit, the manager's merit or promotion pool is used above its budget |

### Approvals (C-09)

On submit, the row's steps are built: Approver 1 → 2 → 3 (snapshot; empty, repeated or same-as-manager skipped)
→ Finance (if the cycle has it) → HR. "Approve" moves the row to the next step; after the last step it is
**approved**. "Send back" (comment required) returns it to the manager as a draft. Every save, submit, approval
and send-back is logged on the row.

### Close (C-12)

HR closes an open cycle when no row is in draft or waiting for approval. For each approved row with a change:
the current salary record ends the day before the effective date and a new one starts on it (reason promotion
if there is a promotion, otherwise merit, otherwise adjustment); a promotion also sets the new grade. Close is
refused, with the list, if someone's current salary has changed since launch or already starts on/after the
effective date. A closed cycle is read-only.

### Excel round-trip (P2-D8)

Download the rows of the current view as .xlsx; upload it back to change Merit %, Merit amount, Promotion amount,
New grade (code), Market adjustment and Comment. Rows are matched by Row ID; only rows the uploader may edit
count. If Merit % changed it wins, otherwise a changed Merit amount is used. All or nothing, errors listed per row.
