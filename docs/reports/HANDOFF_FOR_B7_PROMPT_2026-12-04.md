# Umucyo Bar – handoff for the B7 (Sales) prompt

**Date:** 2026-12-04, after B6 was committed. This replaces
`HANDOFF_FOR_NEXT_PROMPT_2026-12-04.md` (written after B5). Facts marked **[V]** were
checked on 2026-12-04 against Git, the code or a test run. **[A]** marks an assumption.

Part 1 corrects the draft "B6 final review + B7 sales preparation" prompt. Part 2 is the
status. Part 3 is a corrected prompt, ready to paste into Claude Code.

---

## Part 1 – What the draft prompt gets wrong

| Draft prompt says | Actual state **[V]** | Effect on the prompt |
|---|---|---|
| HEAD is `e88d14e` | HEAD is `4b88a0e` | Use the real HEAD |
| B6 is "accepted, not committed" | B6 is committed as `cb5918b`; the legacy fixes are `a097e81`; the B6 docs are `4b88a0e` | **Stage A (B6 commit preparation) is already done.** Drop it, or keep only a short post-commit check |
| B4 `eaee0ca` and B5 `f41394c` are committed, not pushed | Correct. The B4/B5 docs commit `96b55ac` is also local | — |
| "Do not describe 38/39 as C5 without verifying" | Re-run today on `umucyo_live1011_test`: `38 passed, 1 failed (known audit findings), 0 failed (new)`. The one failure is `[known: C5] backup export (get_all_table_rows) excludes org-B rows` | Verified. No extra check needed |
| "Use HTTP 409 for duplicates" | Legacy online checkout answers 409 when the **one-time POS form token** is missing or reused (`pos_controller.php:87-91`). The offline path uses `sync_log.client_id` and answers `duplicate` in the sync result, not 409 (`sync_service.php:109-164`) | The B7 design must choose which contract the API checkout copies (see Part 2 §5) |

The rest of the draft (B7 scope, legacy inspection first, design proposal, parity,
tests, database safety, the stopping point) matches the plan and is kept in Part 3.

---

## Part 2 – Status

### 1. Git **[V]**

- Branch `phase-4-b1-laravel-foundation`. `master` untouched at `5bdf5ce`. No merge, no PR.
- Pushed: `8ada056` (B0), `1766408` (B1 + B1.1).
- Local only, **not pushed** (8 commits ahead of origin):

| Commit | Content |
|---|---|
| `05d29fc` | B2 Eloquent models |
| `e88d14e` | B3 identity & tenancy |
| `eaee0ca` | B4 master data API |
| `f41394c` | B5 inventory & purchasing |
| `96b55ac` | Docs: B4/B5 status |
| `a097e81` | Legacy fixes P-019/P-025 (two missing includes, expense category tenant check) |
| `cb5918b` | B6 money API |
| `4b88a0e` | Docs: B6 status |

- Working tree: only `tests/reference/legacy_report_fingerprint.json` shows as modified.
  Its content is unchanged; only the line endings differ. It is left uncommitted on purpose.

### 2. Phases

| Phase | Status |
|---|---|
| B0–B3 | Done, committed (B0/B1 pushed) |
| B4 Master data | Done, committed |
| B5 Inventory & purchasing | Done, accepted, committed |
| **B6 Money** | **Done, accepted 2026-12-04 (incl. M9), committed `cb5918b`.** Report `docs/reports/B6_MONEY_REPORT.md` |
| **B7 Sales** | **Not started** |
| B8–B12, F0–F8 | Not started (frontend only after B12 acceptance) |

### 3. What B6 delivered (from the report, results re-checked as noted)

- **15 endpoints:** cash sessions (list, current, open, show, close, deposits,
  withdrawals), expenses and expense categories, customer payments, debts and statement,
  purchase pay.
- **`CashLedger` is the only `cash_transactions` writer.** Each type has a fixed
  direction. IN: `sale`, `debt_payment`, `deposit`. OUT: `supplier_payment`, `expense`,
  `owner_withdrawal`, `refund`.
  - Expected cash = opening + in − out.
  - Exact decimals (bcmath `Money`).
  - The session is locked last.
  - B7 must call `CashLedger` for the cash part of a sale (`sale`/IN) and for refunds
    (`refund`/OUT). **Do not build a second ledger.**
- **Parity:** 60/60 steps and 9/9 tables. Legacy PHP 8.2 gives the same output as 8.4.
- **Tests:** Laravel 139 passed, 1 known skip. Legacy suites: reference 92/92,
  acceptance 31/31, login 15/15. Cross-tenant: 38 passed, 1 known C5 (re-verified today).
- **Decisions:** D-026, D-027, P-019 … P-026 in `DECISIONS.md`. M1–M9 are the deliberate
  differences (B6 report §3). M9: an amount that rounds to 0.00 is refused.
- **No schema change.** The real DB and the 10.4 fallback are untouched.

### 4. B7 sources

- **Card:** `docs/reports/B2_B12_EXECUTION_MAP.md` § "B7 – Sales".
  - Expected files: `Actions/Sales/{CreateSale,CancelSale}`, `Services/ReceiptNumberGenerator`.
  - DB: none expected. An idempotency store may need an additive table (approval-gated).
  - Risk: the global UNIQUE `sales.receipt_no` until migration 004.
- **Catalog:** `docs/architecture/BUSINESS_LOGIC_CATALOG.md`, rows W9–W11.
- **Legacy code, starting points [V]:**
  - `create_sale` at `app/Services/sale_service.php:22`. It:
    - checks discount ≥ 0;
    - locks the product per line and refuses with "Not enough stock" (`:85`);
    - freezes `unit_cost = avg_cost` (`:100,171`);
    - handles split payments and credit within the customer limit (customer locked at
      `:131`), with an audited override (`:191`);
    - records cash payments as `cash_transactions` `sale`/in (`:183`);
    - retries up to 3 times on a duplicate `receipt_no` (`:204-205`).
  - `cancel_sale` at `sale_service.php:214`. It:
    - reverses the debt under a lock (`:231-237`);
    - refunds cash as `refund`/out (`:253`);
    - restores stock at the frozen cost (`:269`);
    - reopens the table session (`:278`).
  - `app/Controllers/pos_controller.php`: the checkout and the one-time token.
  - `app/Controllers/sale_controller.php`: roles. Index and receipt need manager or
    cashier; cancel needs manager.
  - `app/Services/sync_service.php`: the offline `pos_sale` path.
- **B6 facts that touch sales:**
  - `debt_payments` never links to a debt;
  - `cancel_sale` refuses a credit sale that already has a repayment;
  - the customer statement (P-026) reads `customer_debts`, so B7's credit sales feed it.

### 5. Idempotency: what exists today **[V]**

| Path | Mechanism | Duplicate answer |
|---|---|---|
| Online POS | `$_SESSION['pos_token']` (random, one-time), set when the POS page loads, checked with `hash_equals` at checkout | HTTP 409, message "This sale form is out of date or was already submitted. Check Sales History, then reload the POS page." |
| Offline sync | `sync_log.client_id` VARCHAR(64), **`UNIQUE KEY uq_sync_client (client_id)`**. The insert happens first; a failed insert means duplicate | `status: duplicate` plus the earlier result, inside the sync response |

**Options for B7 (to be evaluated by Claude Code, not decided here):**

1. **Copy the legacy session token.** A `GET` returns a one-time token; checkout
   consumes it.
   - No schema change.
   - Weak against concurrent duplicates unless the token is consumed atomically.
2. **Reuse `sync_log.client_id`.** This is the existing UNIQUE constraint.
   - No schema change.
   - It mixes online checkouts into the offline log, which B10 must agree with.
3. **A new idempotency table.** This is an additive migration and **needs owner approval
   and a verified backup.**

Whichever option is chosen, concurrent duplicates must be stopped by a database
constraint or a lock, not by a "does it exist?" check first.

### 6. Open owner items

1. **Push B2–B6** (O-12): still not approved.
2. **Start of B7:** this prompt.
3. Optional clean-ups, each needing approval:
   - parity organizations 39–43, 50–53, 60, 64–66 in `umucyo_live1011_test`;
   - `umucyo_b3_restorecheck_test`;
   - two leftover Laravel `migrations` tables.
4. The legacy customer statement page is still broken. Its fix was set for later (P-026).
5. Optional: register MariaDB 10.11 as a Windows service.

---

## Part 3 – Corrected prompt (paste into Claude Code)

```markdown
# UMUCYO BAR – B7 SALES: LEGACY INSPECTION AND DESIGN PROPOSAL

Date: 2026-12-04. Repository C:\xampp\htdocs\umucyo-bar, branch
phase-4-b1-laravel-foundation, expected HEAD 4b88a0e (B6 committed as cb5918b, legacy
fixes a097e81, docs 4b88a0e; B2–B6 not pushed).

## 0. Rules (CLAUDE.md, unchanged)
- No commit, push, merge, PR or deployment without my explicit approval. Do not push B2–B6.
- No reset, clean, stash, discard, overwrite or amend.
- Laravel only on umucyo_dev / umucyo_laravel_test. Never bar_management_db, never the
  frozen MariaDB 10.4 fallback. No migrate:fresh, db:wipe, DROP, TRUNCATE, destructive
  seeders. Any schema change: reason, additive migration proposal, my approval, verified
  backup, copies only.
- Tenant context only from the session. Cross-tenant tests for every tenant change.
- Ledgers append-only; financial records cancelled, never deleted. No silent change to a
  business rule or calculation; document every deliberate difference (B6 style M-list).
- Legacy PHP stays the only production writer. No dual writes. Laravel not user-facing.
- Protected legacy files only with separate approval.
- Real test results only. Do not start B8 or frontend work.

## 1. Quick state check (no commit work: B6 is already committed)
Confirm branch, HEAD, the 8 unpushed commits and that the working tree only shows
tests/reference/legacy_report_fingerprint.json (line endings only). Report any difference.

## 2. Read first
CLAUDE.md, PROJECT_STATUS.md, DECISIONS.md, docs/reports/B2_B12_EXECUTION_MAP.md (B7 card),
docs/architecture/BUSINESS_LOGIC_CATALOG.md (W9–W11),
docs/migration/FEATURE_PARITY_MATRIX.md (sales rows),
docs/architecture/{LARAVEL_PROJECT_STRUCTURE,SECURITY_ARCHITECTURE}.md,
docs/reports/{B5_INVENTORY_PURCHASING_REPORT,B6_MONEY_REPORT}.md,
docs/reports/HANDOFF_FOR_B7_PROMPT_2026-12-04.md, and the skills business-logic,
multi-tenancy-security, offline-pwa, testing-qa, laravel-migration.

## 3. Inspect the legacy sales code (read only)
Trace from HTTP request to DB writes: pos_controller.php (checkout, one-time token),
sale_controller.php (list, receipt, cancel), sale_service.php (create_sale :22,
cancel_sale :214), the sale/payment/debt models and validators, the receipt view,
sync_service.php (offline pos_sale), and the table settle path where it calls sale code.
Document with file:line: routes and fields, roles, validation and exact messages,
transaction boundaries, lock order, stock deduction and movements, frozen unit_cost,
split payments, cash rows, credit and debt creation (limit, override, audit), receipt
number generation and retry, receipt data, cancellation and reversal rules, audit events,
duplicate-request behaviour online and offline. Do not invent missing rules; list gaps
and legacy bugs as findings.

## 4. B7 design proposal (no code yet)
- Exact /api/v1 endpoint list using the B4–B6 conventions (can: before validation,
  404 for foreign ids, LegacyFirstError, legacy messages word for word, RowResource
  without organization_id). For each: method/URI, purpose, role, fields, validation,
  response, error codes, transaction, tenant checks, audit events. No unneeded endpoints.
- Use B5 StockLedger/CostingService and B6 CashLedger (sale/IN, refund/OUT). No second
  ledger.
- Idempotency: compare (1) the legacy one-time token, (2) reusing sync_log.client_id
  (existing UNIQUE key), (3) a new table. It must hold under concurrent duplicates via a
  DB constraint or lock, and must not be bypassable by changing other request fields.
  State the duplicate response (409 or the original result) and why. If a schema change
  is needed: reason + additive migration proposal, then stop.
- Receipt numbers: the global UNIQUE sales.receipt_no risk and the legacy retry.
- Proposed deliberate differences (S1, S2, …) with reasons.

## 5. Parity scenario proposal
Extend the B4–B6 harness (tests/parity/legacy_action_runner.php, scenario JSON, legacy
reference on PHP 8.2, Laravel parity test). Cover: cash sale, split payment, credit sale
within limit, over limit, manager override, insufficient stock, invalid/foreign product or
unit, negative discount, duplicate checkout, concurrent duplicate, receipt, cancellation
(cash refund, debt reversal, restock at frozen cost), repeated cancellation, cancel of a
credit sale with a repayment, role restrictions, rollback on failure. Compare end-state
rows of sales, sale_items, payments, stock_movements, products, cash_transactions,
customer_debts, customers, audit_logs. Expected results come from the real legacy run,
never typed by hand.

## 6. Test plan
Functional, financial integrity (totals, ledger rows, debt balances, decimals, no
double posting), stock integrity, security (4 roles, cross-tenant, organization_id in the
request ignored, unauthorized cancel), concurrency, and the full regression list: Laravel
suite, B4/B5/B6 parity, legacy reference, acceptance, login, cross-tenant (known C5
only), lint, case-sensitive paths, Pint, route list, DB safety checks.

## 7. Stop
Finish with: Git state; legacy findings; endpoint list; idempotency design and any
migration need; parity scenario; test plan; proposed deliberate differences; owner
decisions; recommended next action. Then STOP and wait for my approval before
implementing B7. When B7 is later built, the report is docs/reports/B7_SALES_REPORT.md.
```
