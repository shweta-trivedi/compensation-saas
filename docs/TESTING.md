# Testing the app locally, start to finish

This walks through the whole salary review once: employees → bands → rating scale → cycle → manager
worksheet → approvals → close. About 20 minutes.

## 0. Start everything

In PowerShell, from `compensation-saas`:

```powershell
.\scripts\postgres.ps1 start      # database (skip if already running)
composer dev                      # web server + job worker + Vite
```

Open **http://127.0.0.1:8000/login**.

Emails (invitations, verification links) are not sent locally; they are written to
`storage/logs/laravel.log`.

## Shortcut: skip the HR setup

`php artisan app:demo-data` loads the sample employees, salary bands, exchange rates, the rating
scale and a launched cycle (“Demo review 2027”) into Demo Company. Then go straight to step 5.
Running it again keeps what is already there.

## Test logins (Demo Company)

| Who                   | Email                        | Password     | Used for                                   |
| --------------------- | ---------------------------- | ------------ | ------------------------------------------ |
| Company admin         | `comp_shweta1@yopmail.com`   | your own     | Everything                                 |
| HR Admin              | `hr@acme-demo.com`           | `Test@12345` | Setup, see everyone, final approval        |
| Manager (Rohan Gupta) | `rohan.gupta@acme-demo.com`  | `Test@12345` | Plans increases for his team (8 people)    |
| Finance               | `finance@acme-demo.com`      | `Test@12345` | Finance approval step                      |

A login sees "My team" in the worksheet when its email is the same as an employee's work email.
Rohan's is, so he gets his direct reports.

## 1. Load employees (as HR Admin)

1. **Imports → New import**, upload `resources/samples/employees-sample.csv`.
2. Keep the suggested column matching and continue. The preview shows a few rows with
   deliberate mistakes (e.g. a salary of 38 GBP); these are skipped.
3. Click **Import**. Employees, grades G4–G9, managers, approvers and ratings are loaded (the rating
   period is the one on the mapping step, 2026 by default).
   Importing again updates the same people (matched by Emp ID); it never duplicates them.

Check: **Employees** lists ~50 people; open one to see the profile and pay.

## 2. Salary bands and exchange rates

1. **Salary bands → Upload**, choose `resources/samples/salary-bands-sample.csv` (India, US, UK,
   Singapore; G4–G9). If any row were wrong, nothing would be saved.
2. **Exchange rates**: the company currency is INR, so add rates for the others, effective today
   or earlier, e.g. USD 85.50, GBP 107.25, SGD 63.50.

Check: the **Dashboard** now shows the average compa-ratio and "Where salaries sit in their band";
an employee page shows compa-ratio, penetration and a min–mid–max bar.

## 3. Rating scale

**Rating scale**, add, best first:

| Rating                | Also matches |
| --------------------- | ------------ |
| Outstanding           |              |
| Exceeds Expectations  | Exceeds      |
| Meets Expectations    | Meets        |
| Partially Meets       |              |

The "don't match the scale" box should now be empty.

## 4. Create and launch a review cycle

1. **Review cycles → Create draft**: "Annual review 2027", effective **2027-04-01**.
2. **Settings**:
   - Ratings period: **2026** (already selected: the latest imported period).
   - Merit budget **4%**, promotion **1%**.
   - Tick **Finance approves**, and optionally **lump sum above max** and **proration**.
   - Save. The top box previews who is eligible and why others are not.
3. **Merit grid**: fill guideline % per rating × position, e.g.

   |                      | Below | Q1  | Q2  | Q3  | Q4  | Above |
   | -------------------- | ----- | --- | --- | --- | --- | ----- |
   | Outstanding          | 10    | 9   | 8   | 7   | 6   | 3     |
   | Exceeds Expectations | 8     | 7   | 6   | 5   | 4   | 2     |
   | Meets Expectations   | 6     | 5   | 4   | 3   | 2   | 0     |
   | Partially Meets      | 2     | 1   | 1   | 0   | 0   | 0     |

   Type "1" next to "Set min and max to guideline ±" and click **Apply**, then **Save grid**.
4. **Launch**. Check the **Participants** and **Budget** tabs (Rohan's team has its own budget).

## 5. Manager plans increases (as Rohan)

1. Log in as `rohan.gupta@acme-demo.com`. The dashboard says "Plan increases for 8 people".
2. In the worksheet, click a guideline % to use it, or type a merit %, an amount, a promotion
   (amount + new grade) or a market adjustment. Rows save as you leave a field.
3. Try a merit far above the guideline: the row shows a warning and needs a comment.
4. Watch the budget meter. Going over budget is a warning, not a block.
5. Optional: **Download**, change a few Merit % in Excel, **Upload**.
6. **Submit all**. Rows without a needed comment stay in draft and the message says so.

## 6. Approvals

The sample's Approver 1 for many people is Kavya Reddy or Meera Iyer, who have no login, so:

1. As **HR Admin** → Worksheet → **To approve**: approve on their behalf (HR may approve any step).
2. As **Finance** → **To approve** → approve.
3. As **HR Admin** → approve the final HR step. Try **Send back** on one row with a reason;
   Rohan sees it back in draft, fixes it and submits again.

Each row's **History** button shows every change, approval and send-back.

## 7. Close the cycle

As **HR Admin** → Review cycles → the cycle → **Close cycle**.

- It refuses while rows are still in draft or waiting.
- When closed, open an employee: **Pay history** has the new salary from 2027-04-01 (reason Merit or
  Promotion); promoted people have their new grade.

## Starting over

To repeat the test, create a new cycle (old ones stay as history). For a completely empty database
the local data can be wiped with `php artisan migrate:fresh`. That deletes **everything**, including
your own login, so you would register again.
