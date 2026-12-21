# Spec: Phase 2 — Compensation Engine (C-01 → C-15)

Status: **Part A implemented** (2026-12-21) · Parts B–D: **decisions awaiting review**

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

## Parts B–D — decisions to confirm before building

| #     | Decision                       | Recommendation                                                                                                                                                                                                                                       |
| ----- | ------------------------------ | ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| P2-D1 | What a **review cycle** covers | One cycle = one plan (e.g. "Annual review 2027") with: effective date, eligibility cut-off (hired before X, status active, optional filters on country / grade / department / business unit). Employees can be in only one open cycle at a time.     |
| P2-D2 | **Merit grid** shape           | Rows = performance ratings (the company's own labels, taken from imported ratings); columns = band position (Below range, Q1–Q4, Above range); each cell = guideline % with an allowed min–max. One grid per cycle, optionally one per country.      |
| P2-D3 | What managers can give         | Merit increase (% or amount), plus optional market correction, promotion increase and one-time bonus. Lump-sum instead of increase when above band max (option per cycle).                                                                           |
| P2-D4 | **Budget**                     | Budget % of eligible base salary per cycle, converted to the company currency. Allocated **top-down to each manager's team** (the reporting tree, so a manager's budget includes their sub-teams). Overspend is a warning, not a block (HR decides). |
| P2-D5 | **Approvals**                  | Manager submits → Approver 1 → Approver 2 → Approver 3 (from the employee's imported approvers; empty levels skipped) → HR final. Any approver can edit or send back.                                                                                |
| P2-D6 | **Policy checks** (C-08)       | Outside the grid min–max, above band max, or over budget → a comment is required to submit.                                                                                                                                                          |
| P2-D7 | **Write-back** (C-12)          | When HR closes the cycle, approved increases become new salary records on the cycle's effective date (reason Merit / Promotion / Adjustment).                                                                                                        |
| P2-D8 | Bulk upload of recommendations | HR and managers can download their worksheet to Excel, edit, and upload it (reusing the import engine's checks).                                                                                                                                     |
