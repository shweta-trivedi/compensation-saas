# Compensation SaaS: features by role

**AI Compensation & Promotion Intelligence for mid-market companies.**
A smarter, simpler way to manage employee pay, promotions, budgets and approvals.

This document describes what the product does today, who can do what, and what comes
next. Status as of December 2026.

---

## 1. The product in one paragraph

A company loads its employees (from a spreadsheet or an HR system export) and sets its pay
rules: a salary range for each job level and country, a performance rating scale, and a
yearly raise budget. HR then runs a **review cycle**. Before anyone sees a number, HR can try
budget **scenarios**: "what would 5%, 7% or 10% cost?". Each manager gets a **worksheet** for
their own team, with a suggested raise per person, live budget tracking and warnings when a
proposal breaks a rule. Proposals go through an **approval chain** (first approver → Finance →
HR). When everything is approved, HR **closes** the cycle and the new salaries are saved to each
employee's pay history. Every step is recorded.

---

## 2. Roles

Each user belongs to one company and has one role. People only see what their role allows,
and never another company's data.

| Role                     | Typical person                 | In one line                                                         |
| ------------------------ | ------------------------------ | ------------------------------------------------------------------- |
| **Company Admin**        | Owner, HR director             | Everything, including users, company settings and billing.          |
| **HR Admin**             | HR team                        | Employees, pay rules, review cycles, final approval.                |
| **Compensation Manager** | Reward / comp specialist       | Pay rules, review cycles, budgets and scenarios. No final approval. |
| **Department Manager**   | Line manager                   | Plans raises for their own team; approves when named as approver.   |
| **Finance Approver**     | Finance / CFO office           | Sees pay and budgets; gives the Finance approval.                   |
| **Executive Viewer**     | CEO, leadership                | Sees budget totals and progress; cannot change anything.            |
| **Super Admin**          | Platform owner (not a company) | Separate admin panel: all companies and users.                      |

### What each role can do

| Capability                              | Company Admin | HR Admin  | Comp Manager |      Dept Manager      | Finance | Executive |
| --------------------------------------- | :-----------: | :-------: | :----------: | :--------------------: | :-----: | :-------: |
| Dashboard                               |      ✅       |    ✅     |      ✅      |           ✅           |   ✅    |    ✅     |
| See employees (names, jobs, org chart)  |      ✅       |    ✅     |      ✅      |      ✅ (no pay)       |    –    |     –     |
| Import / edit employees                 |      ✅       |    ✅     |      –       |           –            |    –    |     –     |
| See salaries                            |      ✅       |    ✅     |      ✅      | own team, in worksheet |   ✅    |     –     |
| Salary ranges & exchange rates          |      ✅       |    ✅     |      ✅      |           –            |  view   |     –     |
| Rating scale, review cycles, merit grid |      ✅       |    ✅     |      ✅      |           –            |    –    |     –     |
| Budget scenarios                        |      ✅       |    ✅     |      ✅      |           –            |    –    |     –     |
| Plan raises (worksheet)                 |   all rows    | all rows  |   all rows   |        own team        |    –    |     –     |
| First-approver step                     |   on behalf   | on behalf |      –       |       when named       |    –    |     –     |
| Finance approval                        |      ✅       |     –     |      –       |           –            |   ✅    |     –     |
| HR (final) approval & close cycle       |      ✅       |    ✅     |      –       |           –            |    –    |     –     |
| Invite users, change roles              |      ✅       |   view    |      –       |           –            |    –    |     –     |
| Company settings (currency, format)     |      ✅       |     –     |      –       |           –            |    –    |     –     |

---

## 3. Features available today

### 3.1 Accounts and security

- Company sign-up with a 14-day trial; email verification; password reset.
- Two-factor authentication and **passkeys** (fingerprint / face / security key).
- Invite colleagues by email with a role; change roles; deactivate a user.
- Strict company separation: every record belongs to one company and is filtered automatically.
- Super Admin panel for the platform owner, separate from company data.

### 3.2 Employee data

- **Import** employees from Excel or CSV, up to 20,000 rows:
    - automatic column matching (e.g. "Emp ID", "Work Email", "Date of Joining")
    - a preview before anything is saved
    - errors and warnings per row (missing ID, bad email, duplicates, unknown manager, …)
    - choose the date format and whether to create missing departments and locations
    - nothing is half-imported; history of every import.
- Organization structure built from the import: business units, departments, locations,
  grades, job levels and families.
- **Employee profile**: job, manager and approvers, dates, pay (base, allowances, variable
  target), pay history, ratings, and where the salary sits in its range.

### 3.3 Pay structure

- **Salary ranges (bands)** per grade and country (optionally per job family) with min / mid /
  max and an effective date; add by hand or upload a spreadsheet.
- **Compa-ratio** (salary ÷ range midpoint) and **position in range** (below, Q1–Q4, above) for
  every employee, also across currencies.
- **Exchange rates** with effective dates; multi-currency companies (e.g. INR, USD, GBP, SGD).
- **Rating scale** with aliases, so "Meets", "ME" and "Meets Expectations" all match.

### 3.4 Review cycles

- Create a cycle: effective date, eligibility cut-off, rating period, proration for new joiners,
  filters (countries, grades, departments, business units).
- **Merit grid**: suggested raise and allowed range per rating × position in range.
    - Shown as a colour scale (deeper blue = bigger raise) with a "how to read" guide.
    - Pointing at a box explains it in plain words.
    - Editing is separate from viewing, to avoid accidental changes.
- **Budgets**: merit and promotion pools as a % of payroll, per manager, with roll-up to senior
  managers and HR overrides.
- **Participants**: who is eligible and why others are not.
- Launch, refresh and close, with a full history of who did what and when.

### 3.5 Budget scenario simulator

- Compare up to 8 scenarios side by side with the **current plan** (what managers have entered).
- Merit rules:
    - the same % for everyone
    - a % per rating
    - the merit grid × a factor
- Promotion rules:
    - none
    - what managers have planned
    - "X% of people promoted with a Y% raise" (best rated first, lowest in range first)
- For each scenario:
    - total cost and % of payroll, against the budget
    - one-off lump sums
    - yearly payroll after the raises
    - people above their range max
    - average compa-ratio before → after
    - cost by department
- Quick add 5% / 7% / 10%. **Use as merit grid** turns a chosen scenario into the grid.
- Uses the same rules as the worksheet: proration, lump sums and exchange rates.

### 3.6 Manager worksheet

- Each manager sees only their own team. HR and comp managers see everyone, with a filter for
  rows waiting for them.
- Per person:
    - current pay, compa-ratio, position in range and range max
    - the suggested raise, which can be applied with one click
- Enter merit as a % or an amount, plus promotion (amount + new grade) and market adjustment.
  The new salary and % increase are calculated live.
- **Policy checks**: outside the guideline, above the range max (the excess can be paid as a
  one-off lump sum) and team over budget. A comment is required when a rule is broken.
- Live **budget bars** for merit and promotion pools.
- Saves as you type; change history per person.
- **Excel round-trip**: download, edit offline, upload. All-or-nothing, with errors per row.

### 3.7 Approvals and close

- Approval chain per person: up to three named approvers, then Finance (optional), then HR.
- Approve or **send back with a reason** for one row, selected rows or all.
- HR can act on behalf of an approver who has no login.
- **Close cycle**: blocked while rows are open. Approved raises become new salaries from the
  effective date, with conflict checks if pay changed in the meantime.

### 3.8 Dashboard

- Personal to-do list: "Plan increases for 5 people", "3 increases waiting for your approval".
- Set-up checklist for a new company.
- Headcount, new hires, average compa-ratio, people outside their range.
- Chart of where salaries sit in their range (with a table view).
- Review cycle progress and budget used.

### 3.9 Built for the UK, US, Canada and beyond

- Number and date format per company:
    - United States: $8,113,655 · Apr 1, 2027
    - United Kingdom: 1 Apr 2027
    - Canada (English or French), Australia
    - India: ₹81,13,655
- Any currency; company currency for budgets, local currency for each person.
- Light and dark mode; colours chosen for readability (WCAG AA contrast).

---

## 4. Typical yearly flow

```
HR / Comp Manager                Managers                 Approvers               HR
─────────────────                ────────                 ─────────               ──
Import employees
Set ranges, ratings, rates
Create cycle, set budget
Try scenarios → pick one
Launch cycle  ───────────────▶   Plan raises
                                 (guideline, budget,
                                  policy checks)
                                 Submit  ─────────────▶   First approver
                                                          Finance  ────────────▶  Final approval
                                 ◀──── Send back (reason) ◀────────────────────── Close cycle
                                                                                  → new salaries
```

---

## 5. Coming next

| Area         | Feature                                                                                                                          | Status  |
| ------------ | -------------------------------------------------------------------------------------------------------------------------------- | ------- |
| Promotions   | Nominations with **salary and annual department-budget impact** before approval                                                  | Next    |
| AI           | **Pay explanations**: why this raise, and where the person sits against the range (numbers from our calculations, words from AI) | Planned |
| AI           | **Promotion readiness**: evidence needed, missing skills, what the manager must justify                                          | Planned |
| Integrations | Ready-made **Workday and BambooHR** export formats; then live BambooHR sync                                                      | Planned |
| Reports      | Pay equity / gender pay gap, pay transparency, cycle reports                                                                     | Planned |
| Letters      | Raise and promotion letters                                                                                                      | Planned |
| Off-cycle    | Raises outside the yearly cycle                                                                                                  | Planned |
| Enterprise   | Single sign-on (Okta, Microsoft), SCIM, data residency, SOC 2                                                                    | Later   |

AI features will be switched on per company. No names or emails are sent to the AI, and
every AI answer is saved for audit.
