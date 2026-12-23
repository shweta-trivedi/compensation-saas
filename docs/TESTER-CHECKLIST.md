# Tester checklist: Compensation SaaS (Demo Company)

Tick each box as you go. For each failure, write down the check ID (for example
**HR-07**), what you did, what you expected and what happened, and add a screenshot.

You don't need to know HR. Everything is set up for you, so you only play each person.

---

## 1. Before you start

1. Open **http://127.0.0.1:8000** in Chrome.
2. Ask the developer to run `php artisan app:demo-data` once. It loads 39 sample employees,
   salary ranges, ratings and a review called **"Demo review 2027"**, and creates the logins below.
3. Use a **private/incognito window per person**, or log out between people.
4. Emails (invites, verification) are not sent. The developer can find them in
   `storage/logs/laravel.log`.

### Logins (password for all: `Test@12345`)

| ID   | Person                        | Email                          | Role                 |
| ---- | ----------------------------- | ------------------------------ | -------------------- |
| ADM  | Company Admin                 | `admin@acme-demo.com`          | Org Admin            |
| HR   | HR Admin                      | `hr@acme-demo.com`             | HR Admin             |
| CMP  | Compensation Manager          | `comp@acme-demo.com`           | Compensation Manager |
| MGR1 | Rohan Gupta (Engineering, IN) | `rohan.gupta@acme-demo.com`    | Department Manager   |
| MGR2 | James Whitaker (Sales, UK)    | `james.whitaker@acme-demo.com` | Department Manager   |
| APR  | Kavya Reddy (Head of People)  | `kavya.reddy@acme-demo.com`    | First approver       |
| FIN  | Finance Approver              | `finance@acme-demo.com`        | Finance Approver     |
| EXE  | Executive Viewer              | `exec@acme-demo.com`           | Executive Viewer     |

### Words you'll see

- **Salary range (band):** the minimum to maximum pay for a job level in a country.
- **Compa-ratio:** salary ÷ middle of the range. 1.00 = exactly the middle, 0.90 = below, 1.10 = above.
- **Q1–Q4:** which quarter of the range the salary sits in (Q1 = low, Q4 = near the top).
- **Review cycle:** the yearly pay-rise round.
- **Merit:** a pay rise for performance. **Guideline:** the suggested merit %.
- **Lump sum:** a one-off payment instead of a rise when someone is already at the top of their range.
- **Approval chain:** Manager submits → First approver → Finance → HR (final).

---

## 2. Everyone (do these once per login)

- [ ] **ALL-01** Log in with the email and password. → Dashboard opens with "Good morning/afternoon/evening, ‹name›".
- [ ] **ALL-02** Wrong password. → Clear error message; you are not logged in.
- [ ] **ALL-03** The navy **top bar** shows only this role's menu:
    - Manager: **Home · Pay review · People**
    - Finance: **Home · Approvals · Pay ranges ▾**
    - Executive: **Home**
    - HR / Compensation: **Home · People ▾ · Pay setup ▾ · Reviews ▾** (HR also **Admin ▾ → Users**)
    - Company Admin: the HR menu plus **Admin ▾ → Users, Company settings**
- [ ] **ALL-03a** The current page is bold with a gold underline; menus with ▾ open a list with a short description per item; a breadcrumb bar under the top bar shows where you are (not on Home).
- [ ] **ALL-03b** Home shows one gold **main action** for this role (e.g. Manager: "Plan my team's raises"; HR: gold Review cycles plus an outlined Worksheets button).
- [ ] **ALL-03c** On a phone-sized window the menu becomes a ☰ button that opens the same links.
- [ ] **ALL-04** Open a page you should NOT see by typing its address (e.g. `/bands`, `/settings/users`). → "Forbidden" or redirect; no data shown.
- [ ] **ALL-05** Avatar initials at the top right look right, with your name and role next to them (e.g. "HR Admin (test)" → **HA**).
- [ ] **ALL-06** Settings → Profile: change your name and save. → Success message; the new name appears in the sidebar.
- [ ] **ALL-07** Settings → Appearance: switch Dark mode. → All text stays readable; switch back.
- [ ] **ALL-08** Log out. → Back on the login page; the browser Back button does not show private data.

---

## 3. Department Manager: Rohan Gupta (MGR1)

Should see: Home, Pay review, People. Should **not** see: salary ranges, review-cycle setup, users.

- [ ] **MGR-01** Dashboard shows **"Plan increases for N people"**. Click it. → Worksheet opens on **My team**.
- [ ] **MGR-02** Only Rohan's own team is listed (Aditya Sharma, Priya Nair, Ananya Das, Karthik Raman, …). Nobody from Sales or Finance.
- [ ] **MGR-03** Each row shows current pay, compa-ratio, Q1–Q4, the range max, and a blue **guideline** chip with its min–max.
- [ ] **MGR-04** Click the guideline chip. → Merit % fills in, the amount is calculated, and **New salary** and the green **+x%** update.
- [ ] **MGR-05** Type a Merit **amount** instead of %. → The % is calculated back.
- [ ] **MGR-06** Give someone a Merit % above the guideline max (e.g. 20). → Warning "Outside guideline"; the comment box turns orange and says **Required**.
- [ ] **MGR-07** Try **Submit** with that row still missing a comment. → Blocked with a clear message. Add a comment → Submit works.
- [ ] **MGR-08** Give a raise that takes someone above their range max. → Warning "Above range max" (and part may become a lump sum, if the cycle allows it).
- [ ] **MGR-09** Promotion: enter a promotion amount and pick a new grade. → New salary includes it.
- [ ] **MGR-10** Adjustment: enter a market adjustment. → New salary includes it.
- [ ] **MGR-11** Budget bars at the top move as you type and show "x% used · amount left". Go over budget. → Bar turns red, and rows show "Over budget".
- [ ] **MGR-12** Reload the page. → Everything you typed is still there (it saves as you go).
- [ ] **MGR-13** Search box and the status filter narrow the list correctly.
- [ ] **MGR-14** **Download** the worksheet. → An Excel file with the team and the numbers you typed.
- [ ] **MGR-15** Change a Merit % in Excel and **Upload** it. → The change appears on screen.
- [ ] **MGR-16** Upload a file with a wrong value (e.g. merit "abc"). → Clear error naming the row; **nothing** is saved.
- [ ] **MGR-17** Click the history icon on a row. → The list of changes, with who made each one and when.
- [ ] **MGR-18** Tick all rows → **Submit all**. → Status becomes **Waiting**; fields are locked.
- [ ] **MGR-19** **Employees** page: Rohan sees the employee list and profiles (names, jobs, managers) but **no salary, compa-ratio or pay history** anywhere outside the worksheet.

### Department Manager: James Whitaker (MGR2)

- [ ] **MGR-20** James sees **only** his Sales team (Olivia Bennett, Harry Evans, Emily Clarke, …), not Rohan's.
- [ ] **MGR-21** His team's pay is in **GBP (£)** and amounts look right.
- [ ] **MGR-22** Plan raises for 2 people and submit only those 2 (tick them). → Only those 2 become Waiting.

### Career ladder and promotion preview (PRO)

Profile checks as HR; worksheet checks as Rohan (MGR1).

- [ ] **PRO-01** HR → Employees → any employee with a grade. → **Career ladder** section: senior grades on top, a teal range bar per grade with a dark middle mark, a navy dot with the person's initials on today's grade, small initial dots for the others.
- [ ] **PRO-02** Point at (or Tab to) a bar or dot. → A dark label shows the range or amount.
- [ ] **PRO-03** **Show as table**. → Min, middle, max, number of others and their median per grade.
- [ ] **PRO-04** Rohan, worksheet: click **Career ladder** under Promotion. → A panel slides in from the right: navy header, promotion fields, a **Today** card, the ladder.
- [ ] **PRO-05** In the panel, enter a promotion amount and a higher grade. → Card says **Promotion**, new salary, +x%, Within/Below/Above range, compa-ratio, gap to the median; on the ladder a gold dot moves to the new grade and a dashed ring stays at today.
- [ ] **PRO-06** Promotion that passes the new grade's max. → Red **Above range** and how far above the max.
- [ ] **PRO-07** Others on Rohan's ladder: no initials or single salaries; only a grey diamond (median) for grades with 3+ others; a note explains why.
- [ ] **PRO-08** Rohan opens an employee profile. → No Career ladder (no pay outside the worksheet).

---

## 4. First approver: Kavya Reddy (APR)

- [ ] **APR-01** Dashboard shows **"N increases waiting for your approval"** (after MGR-18). Click it. → Worksheet opens on **To approve**.
- [ ] **APR-02** Only rows waiting for **her** are listed; she cannot edit the numbers.
- [ ] **APR-03** **Send back** one row with a reason. → That row goes back to Rohan as **Draft**, and Rohan sees the reason (check as MGR1).
- [ ] **APR-04** Send back without a reason. → Blocked: a reason is required.
- [ ] **APR-05** **Approve** the rest (gold button). → The rows move on to Finance ("Waiting for Finance").

---

## 5. Finance Approver (FIN)

Should see: Home, Approvals, Pay ranges ▾, budget figures. Should **not** see: employee setup, users.

- [ ] **FIN-01** Dashboard shows the rows waiting for Finance.
- [ ] **FIN-02** Rows not yet approved by Kavya are **not** in Finance's list.
- [ ] **FIN-03** Approve all. → Rows move to **HR** for final approval.
- [ ] **FIN-04** Send one back with a reason. → It returns to the manager as Draft.

---

## 6. HR Admin (HR)

Should see: everything except billing and company settings.

### Set-up screens

- [ ] **HR-01** **Employees**: the list shows 39+ people with compa-ratio; search and filters work; open a profile and check Pay history and the band position.
- [ ] **HR-02** **Imports**: upload `resources/samples/employees-sample.csv`. → The preview shows errors on purpose (a missing ID, a bad email, a duplicate). Fix-or-skip works; commit imports the valid rows.
- [ ] **HR-03** **Salary bands**: add a band, edit it, delete it. Upload `resources/samples/salary-bands-sample.csv`. → Rows added or updated; errors are clear.
- [ ] **HR-04** **Exchange rates**: add USD = 85.50. → Listed with its date; foreign salaries show compa-ratio.
- [ ] **HR-05** **Rating scale**: add, rename, reorder and delete a rating; an alias (e.g. "Meets") matches imported ratings.

### Review cycle

- [ ] **HR-06** **Review cycles → New**: create "Test cycle", effective date next April. → Opens as **Draft**.
- [ ] **HR-07** **Settings tab**: budgets 4% merit / 1% promotion; turn Finance approval on; save. → Saved message.
- [ ] **HR-08** **Merit grid tab** (view mode): the "How to read this grid" box explains rows, columns and boxes, with a gold **Example** sentence.
- [ ] **HR-08a** Point at a box. → Its row and column light up in gold, and the sentence under the grid reads it in plain words (e.g. "Meets Expectations, Q1 (lowest quarter): suggest 5% raise…").
- [ ] **HR-08b** Click **Edit grid** (or click a box). → Boxes become editable. Change a % → the colour updates (deeper blue = bigger raise). **Cancel** puts the old values back.
- [ ] **HR-08c** "Set min and max to guideline ± 1" → **Apply** fills min/max. **Save grid** → saved message; back to view mode.
- [ ] **HR-09** Enter min greater than max in a cell and save. → Clear error; nothing broken.
- [ ] **HR-10** **Participants tab**: shows who is eligible and why others are not (e.g. joined after the cut-off, on leave, no salary).
- [ ] **HR-11** **Launch / Open** the cycle. → Managers see it on their dashboard.
- [ ] **HR-12** **Budget tab**: totals by manager; numbers match the worksheets.

### Budget scenarios ("Demo review 2027" → **Scenarios** tab)

- [ ] **SCN-01** The tab shows a dashed **Current plan** card (what managers entered) and the starter scenarios **5%**, **7%** and **10% + 10% promoted**.
- [ ] **SCN-02** The "Total cost compared with the budget" bars: each scenario has a blue bar; the dark line is the budget; each row says **within** (green tick) or **over** (orange warning).
- [ ] **SCN-03** Check one card by hand: 5% for everyone ≈ 5% of the payroll shown at the top (a little less if some people joined mid-year).
- [ ] **SCN-04** **Quick add 7%** → a new "7% for everyone" card appears.
- [ ] **SCN-05** **New scenario** → choose "A % for each rating" (e.g. Outstanding 10, Exceeds 7, Meets 4, Partially 0) → Add. → The card text describes it and the cost changes.
- [ ] **SCN-06** Edit a scenario → "Promote a share of people": 10% of people, 12% raise. → "People promoted" shows about 10% of the eligible people; the Promotions line is not zero.
- [ ] **SCN-07** "The merit grid × 1.2" → costs more than "× 1".
- [ ] **SCN-08** Leave the % empty and save. → Clear message ("Enter the merit %"); nothing saved.
- [ ] **SCN-09** **By department** on a card opens a table: cost and % of pay per department.
- [ ] **SCN-10** Big raises (e.g. 25%) → "of which one-off lump sums" appears and "Above their range max" may show a number.
- [ ] **SCN-11** **Use as merit grid** on "7% for everyone" → asks to confirm → the Merit grid tab now shows 7% (6–8%) in every box.
- [ ] **SCN-12** Add scenarios until there are 8. → Quick add buttons are disabled / a clear limit message.
- [ ] **SCN-13** Delete a scenario → it disappears; the Current plan card cannot be deleted.
- [ ] **SCN-14** A Department Manager or Finance user opening the cycle's Scenarios link → Forbidden.

### Approving and closing ("Demo review 2027")

- [ ] **HR-13** Worksheet → **Everyone**: HR sees all employees and all statuses.
- [ ] **HR-14** **To approve**: final approval of the rows Finance approved. → **Approved** (teal).
- [ ] **HR-15** HR can approve a first-approver step **on behalf** of someone who has no login.
- [ ] **HR-16** Try **Close cycle** while some rows are still Draft or Waiting. → Blocked, with a list of what is open.
- [ ] **HR-17** Approve or send back the rest, then **Close cycle**. → Asks to confirm; then status **Closed**; the worksheet becomes read-only.
- [ ] **HR-18** Open one approved employee → **Pay history** shows the new salary from the effective date.
- [ ] **HR-19** **History tab** on the cycle: every launch, submit, approve, send back and close is listed with who and when.
- [ ] **HR-20** **Users**: HR can see users but cannot invite or change roles (unless the rules say otherwise; note what you see).

---

## 7. Compensation Manager (CMP)

- [ ] **CMP-01** Can manage salary bands, exchange rates, the rating scale and review cycles (same as HR-03 to HR-12, and SCN-01 to SCN-13).
- [ ] **CMP-02** **Cannot** give the HR final approval (no Approve button for the HR step).
- [ ] **CMP-03** Cannot import employees or manage users.

---

## 8. Executive Viewer (EXE)

- [ ] **EXE-01** Dashboard shows review-cycle progress and budget totals.
- [ ] **EXE-02** **Cannot** see individual salaries, edit anything or approve.
- [ ] **EXE-03** Typing `/employees`, `/bands`, `/cycles` or `/worksheet` directly is blocked, or shows no pay data.

---

## 9. Company Admin (ADM)

- [ ] **ADM-01** Sees every menu, including **Users** and **Company settings**.
- [ ] **ADM-02** **Users → Invite**: invite `new.person@example.com` as Department Manager. → Listed as pending. (The invite link is in the log.)
- [ ] **ADM-03** Change a user's role. → Their menus change on their next page load.
- [ ] **ADM-04** **Company settings → Number and date format**: the preview shows an example.
    - [ ] Pick **United States** and save. → All screens show `$8,113,655` style numbers and `Apr 1, 2027` dates.
    - [ ] Pick **United Kingdom**. → `1 Apr 2027`.
    - [ ] Pick **India**. → `₹81,13,655`.
    - [ ] Pick **Canada (French)**. → `8 113 655 $` and `1 avr. 2027`.
    - [ ] Check this on the Dashboard, Worksheet, Employee profile, Salary bands and Exchange rates: every screen must use the same format.

---

## 10. Super Admin (platform owner only)

- [ ] **SUP-01** `http://127.0.0.1:8000/admin`: lists all companies and users.
- [ ] **SUP-02** A normal company user opening `/admin`. → Blocked.

---

## 11. Data safety (very important)

- [ ] **SEC-01** A manager can never see another manager's team, even by changing the ID in the address bar (e.g. `/worksheet/1?view=all`).
- [ ] **SEC-02** People in one company never see another company's data. Register a new company and check that it starts empty.
- [ ] **SEC-03** Submitted or approved rows cannot be edited by the manager.
- [ ] **SEC-04** After the cycle is closed, nobody can change its numbers.

---

## 12. Look and feel (note anything that feels off)

- [ ] **UX-01** Text is easy to read; no text sits on a colour that makes it hard to read.
- [ ] **UX-02** Buttons look clickable; the main action on each page is obvious.
- [ ] **UX-03** Messages after saving or with errors are clear and in plain English.
- [ ] **UX-04** Pages load in under ~2 seconds.
- [ ] **UX-05** Laptop (1366 px wide) and a large screen both look fine; the worksheet scrolls sideways without breaking.
- [ ] **UX-06** Words that are confusing or too "HR-ish": list them.

---

## Bug report template

```
ID:            MGR-07
Login:         rohan.gupta@acme-demo.com
Steps:         1) … 2) … 3) …
Expected:      …
What happened: …
Screenshot:    attached
Browser:       Chrome 1xx, Windows
```
