# Backend open items (B12, updated for B13)

**Date:** 2026-12-07 · **Branch:** `phase-4-b1-laravel-foundation` · Decision P-063 (D-048).

Every item the B1–B12 backend work left open on purpose. None of them blocks the acceptance of the
backend, but each needs the approval or phase named in its row. Labels: **[V]** verified on
2026-12-07, **[R]** read from the cited document.

## 1. Database and data (need a schema change or a data change, a backup and owner approval)

| # | Item | Found in | Why it waits | Needs |
|---|---|---|---|---|
| O1 | **Migration 004:** the global UNIQUE keys on category names, supplier codes, `uq_area_name` and `uq_table_code` make one organization's name or code refuse another's. Laravel answers the same "already exists" message as legacy | B4 report §findings 2, B5, B8 T8, P-036 [R] | Schema change on the real DB, shared with the legacy app | Design, backup, owner approval |
| O2 | The PUR/SUP/EXP (and customer, product) code sequences are global, not per organization | P-022 [R] | Goes with O1 | Same as O1 |
| O3 | **Strict SQL mode review:** the connection keeps the server `sql_mode` (non-strict). Bad enum values become `''` in legacy | D-014, P-010, P-014 [R] | Legacy behaviour depends on it | Review, then owner approval |
| O4 | **Test data:** about 154 areas, 162 tables and 152 tabs of test residue, and organization 2 (`te2`) to classify | P-008, D-011 [R] | Deletion needs a classification and its own approval | Classification report, backup, approval |
| O5 | Organization settings beyond the name (currency, time zone, address, logo) | B11 U5, P-057 [R] | `organizations` has no such columns | Schema change, product decision |

## 2. Business rules (need a business decision)

| # | Item | Found in | Needs |
|---|---|---|---|
| O6 | Cancelling a purchase does not reverse its supplier payments (known gap, kept as legacy) | P-022 [R] | Owner decision on the rule, then both apps |
| O7 | T9 and T12 kept as legacy in the table tabs | P-036, B8 report [R] | Owner decision if they should change |

## 3. Offline client and frontend phase (F0–F8)

| # | Item | Found in | Needs |
|---|---|---|---|
| O8 | **S8:** `offline.js` blocks offline tab payments and offline expenses (their forms carry `data-online-only` fields). The server accepts both | B10 report §5 [R] | Frontend phase |
| O9 | **S10:** the client treats a 429 answer as "no clear answer" and marks the item rejected after three. The server now has its own sync limit (300/min, P-061), but the client should keep the item pending and wait for `Retry-After` | B12 proposal §3 [R], `offline.js:495-530` | Frontend phase |
| O10 | `tests/browser/offline.spec.js` still points to `/bssbms3modn`; `tests/other_feature_test.php` is stale (S3) | `CLAUDE.md` §14 [R] | Frontend phase, test clean-up |
| O11 | The Laravel API has no screens; every feature still runs in the legacy app | D-019 [R] | F0–F8, then a cutover approval per module (P-004/P-005) |

## 4. Repository clean-up (needs approval to remove tracked files)

| # | Item | Found in | Needs |
|---|---|---|---|
| O12 | ~~Leftover `tests/_test_head*.php`; GitHub checks only lint~~ **Closed 2026-12-18 (D-140):** the five files removed (Git history keeps them), and the GitHub checks also run the Laravel suite on an empty MariaDB 10.11 | [V] | – |
| O13 | `count_active_owners()` in the protected `app/Models/user_model.php` is no longer called (K3) | B11 A2 [R] | Approved clean-up of a protected file |
| O14 | `tests/reference/legacy_report_fingerprint.json` differs from `HEAD` in line endings only; kept out of every commit on purpose | Standing rule [V] | Owner decision |

## 5. Product features postponed

| # | Item | Found in | Needs |
|---|---|---|---|
| O15 | Invitations (new table and outgoing mail) | P-055 [R] | Design, schema change, approval |
| O16 | Restore or import of an organization export | P-007, P-053 [R] | Its own design and approval |
| O17 | Organization slug change (renaming keeps the old slug in export file names) | B11 A3 [R] | Platform operation, if wanted |

## 6. Deployment and cutover

| # | Item | Found in | Needs |
|---|---|---|---|
| O18 | Web routing between legacy and Laravel (`platform/` is web-denied today) | P-004 [R] | Cutover approval per module |
| O19 | Production server, HTTPS, backups and the deployment runbook | P-003, `CLAUDE.md` §15 [R] | Owner approval; run by the owner |
| O20 | ~~Push of the B10 and B11 commits~~ – **done** 2026-12-07 (D-051) | Git [V] | – |

## 7. Added by B13 (gap closure, D-056)

| # | Item | Found in | Needs |
|---|---|---|---|
| O21 | **The real `bar_management_db` does not have the B13 schema** (`card` in the three payment enums; tables `password_reset_tokens`, `user_preferences`, `plans`, `organization_subscriptions`). Applied only on the copies. Legacy screens still in use at the cutover would not list card amounts by method | `B13_GAP_CLOSURE_REPORT.md` [V] | Cutover plan (F8), backup, production migration approval |
| O22 | Password reset e-mail: SMTP settings at deployment (development uses the `log` mailer); the frontend page `/reset-password` that the link opens is part of F1 | B13 G1 [V] | Deployment (O19), F1 |
| O23 | The plan outlet limit (`max_locations`) is stored but not enforced: there is no outlet/location API yet | B13 G6 [V] | Branches feature, product approval |
| O24 | The subscription status (`trial`, `active`, `past_due`, `cancelled`) is informational; access is blocked only by organization suspension. No prices, billing or payment provider | B13 G6, D-055 [V] | Product decision (CLAUDE.md §11, §17) |

## 8. Added by the waiter areas (D-105/D-106)

| # | Item | Found in | Needs |
|---|---|---|---|
| O25 | ~~Area names and table codes unique across all organizations~~ **Closed on the copies (D-126)**; the live database still has the old rules | Migration `2026_12_15_000002` [V] | Run it at the cutover, with a backup and its own approval |
| O26 | The live `bar_management_db` has neither the `waiter` role nor `waiter_assignments` | D-102, D-106 [V] | Tables cutover plan, production migration approval |

## 9. Added by super admin step B (D-111)

| # | Item | Found in | Needs |
|---|---|---|---|
| O27 | ~~CSV exports write formulas as typed~~ **Closed 2026-12-18 (D-140):** `CsvWriter::safe` puts an apostrophe before text starting with `=`, `+`, `-`, `@`, tab or return (numbers such as `-500` stay as they are), in the report exports and the per-bar data export. XLSX already wrote text as text | [V] | – |

## 10. Added by super admin step C, billing (D-116)

| # | Item | Found in | Needs |
|---|---|---|---|
| O28 | The live `bar_management_db` has no plan prices and no `platform_invoices`, `platform_invoice_lines`, `platform_invoice_payments` | D-115 [V] | Cutover plan, backup, production migration approval |
| O29 | The printed invoice shows only "Umucyo Bar, Kigali, Rwanda" until `BILLING_SELLER_*` is set; the daily overdue check needs cron on the server | `platform/config/billing.php`, `platform/routes/console.php` [V] | Owner's business details; deployment |
| O30 | Voiding a payment does not move "Paid until" back | D-116, by design [V] | The super admin corrects the subscription by hand |

## 11. Added by platform account and security (D-119, D-120)

| # | Item | Found in | Needs |
|---|---|---|---|
| O31 | The live `bar_management_db` has none of `platform_admin_authenticators`, `platform_admin_backup_codes`, `platform_password_resets`, `platform_settings` | D-120 [V] | Cutover plan, backup, production migration approval |
| O32 | Reset e-mails go to the log file in development; no real e-mail is sent | `MAIL_MAILER=log` [V] | SMTP account at deployment |
| O33 | Authenticator secrets are encrypted and backup codes hashed with `APP_KEY`: losing or changing the key makes them unusable | `SecondFactor` [V] | Back up `APP_KEY` safely; otherwise run `umucyo:platform-admin:recover` |
| O34 | The authenticator app is optional; an administrator without it signs in with the password alone and cannot reset it alone | D-120 [V] | Owner may later decide to require it |

## 12. Added by the landing page and self sign-up (D-123)

| # | Item | Evidence | Needed before closing |
|---|---|---|---|
| O35 | ~~Names shared by all bars block public sign-up~~ **Closed on the copies (D-126).** Still open: record numbers (`PRD-`, `SUP-`, `CUS-`, `EXP-`, purchases, receipts) share one platform sequence. `migrate:rollback` is blocked on purpose; the undo is the migration's `down()`, possible only while no two bars share a name | `MIGRATION_004_PLAN.md`, `NamesPerOrganizationTest` [V] | Numbers: a later step, before there are many bars |
| O36 | ~~The e-mail address is not verified at sign-up~~ **Built (D-130)**: a code before the bar is created. Sign-up stays closed online until a mail account is set (O32) | `PendingSignUp` [V] | SMTP account on the server, then a test with a real mailbox |
| O37 | "Book a demo" needs `LANDING_WHATSAPP` or `LANDING_EMAIL`; without one the button is hidden online | `config/landing.php` [V] | Number and e-mail given 2026-12-15, set on the development computer; set both on the server too. The e-mail will change later |
| O38 | Privacy and terms texts are needed before personal data is collected online | Drafts in `platform/resources/legal/`, pages `/privacy` and `/terms` built (2026-12-15), hidden online while a text has open points [V] | Owner fills the open points (`docs/legal/README.md`), a lawyer reviews. Sign-up records the acceptance (D-129) and stays closed online until both texts are finished |
| O39 | The trial end date is recorded but does not stop access; only Suspend does (D-108) | `OrganizationSubscription` [V] | None unless the owner decides otherwise |
