# Deployment security checklist

Settings to switch on when the app goes live. None of them needs code changes; they are server
and hosting settings. Tick each one before inviting a real company.

## What this protects, and what it does not

| Layer                                                                       | Protects against                                           | Status                       |
| --------------------------------------------------------------------------- | ---------------------------------------------------------- | ---------------------------- |
| Access control in the app: company separation, roles, audit trail           | People seeing pay they should not                          | ✅ Built                     |
| Row-level security in PostgreSQL: the database's own lock between companies | A code bug or raw query reaching another company's rows    | ✅ Built (roadmap Q-02)      |
| Encryption in transit (HTTPS, encrypted database connection)                | Someone reading traffic on the network                     | ☐ At launch (this checklist) |
| Encryption at rest (encrypted database storage and backups)                 | A stolen disk or a leaked backup file                      | ☐ At launch (this checklist) |
| Field-level encryption of salary columns                                    | Someone who can log in to the database, or a database dump | ☐ Deferred (roadmap Q-03)    |

Only after the launch items are done may the website and sales answers say **"encrypted in transit
and at rest"**. Do not say "salaries are encrypted in the database" until Q-03 is built.

## 1. HTTPS everywhere

- [ ] SSL certificate on the domain (Let's Encrypt or the hosting provider's).
- [ ] HTTP redirects to HTTPS.
- [ ] `APP_URL=https://your-domain`
- [ ] `SESSION_SECURE_COOKIE=true` (cookies are only sent over HTTPS).

## 2. Encrypted database connection

- [ ] `DB_SSLMODE=require` in the production `.env`. (Locally it is `prefer`.)
- [ ] The database accepts connections only from the app server (private network or firewall rule).

## 3. Encrypted database storage and backups

- [ ] Use a managed PostgreSQL 17 service (for example AWS RDS, DigitalOcean, Azure or Google Cloud SQL)
      with **storage encryption switched on**. On most providers it is on by default; check it.
- [ ] Automatic daily backups on, and the backups are encrypted (they are when storage encryption is on).
- [ ] A restore has been tested once (see roadmap Q-05).

No code or speed impact: the provider encrypts the disk; PostgreSQL still sees normal numbers, so
totals, sorting and reports work as before.

## 4. Application secrets

- [ ] `APP_ENV=production` and `APP_DEBUG=false` (debug pages can show data and settings).
- [ ] `APP_KEY` generated on the server with `php artisan key:generate`, stored in the hosting
      provider's secrets store, backed up somewhere safe, and never committed to git.
      It encrypts cookies and two-factor secrets today (and sessions with SESSION_ENCRYPT), and would encrypt salaries after Q-03:
      losing it means losing that data.
- [ ] `SESSION_ENCRYPT=true`
- [ ] `LOG_LEVEL=warning`, and no salaries written to logs.

## 5. Database access

- [ ] The app uses its own database user that can read and write the app's tables only.
      It must **not** be a superuser and must not have BYPASSRLS: either would switch off
      row-level security, the database's own lock between companies.
- [ ] Only named people can log in to the production database directly, each with their own account.

## Later: field-level encryption (roadmap Q-03)

Build it when a customer asks for it (usually larger, enterprise buyers).

- Salary columns are encrypted by the app (Laravel `encrypted` cast, AES-256) before they are saved,
  so the database and its dumps only hold unreadable text.
- Columns: employee base salary and pay component amounts; review cycle base salary, band amounts,
  merit, lump sum, promotion, adjustment and new salary.
- Cost: the database can no longer add up, sort or filter salaries. Budget reports, the dashboard,
  scenarios and future reports calculate in PHP instead. At mid-market size (a few thousand people
  per company) this is not noticeable; very large companies would need cached totals.
- Keys: keep `APP_KEY` in a secrets vault; rotate with `APP_PREVIOUS_KEYS`. For enterprise, use one key
  per company held in a key service (AWS KMS, Azure Key Vault), so deleting a company's key makes
  its data unreadable for good.
