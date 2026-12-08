# Phase 10 test report

## Environment
- Ubuntu 24.04 container, PHP 8.3.6, Node 22.23 / npm 10.9.
- MariaDB 10.11.14 (local), with these databases:
  - `mezaplus_testing` for the test suite;
  - a throwaway database `mz10_scratch` for the clean install, idempotent seeding and rollback (dropped afterwards);
  - `mezaplus` for local development: Phase 09 demo data upgraded in place with `migrate`, plus a fictitious loyalty
    programme, rewards, members and vouchers for the screenshots.
- No real mail or SMS was sent; no external service was called.
- Chromium and Playwright for the UI walkthrough.
- Date: 2026-12-08.

Test command (rows 2–4):
```bash
DB_USERNAME=... DB_PASSWORD=... DB_HOST=127.0.0.1 PAO_DISABLE=1 php vendor/bin/phpunit --order-by=random
```

## Commands and results
| # | Command | Exit | Result |
|---|---|---|---|
| 1 | `php vendor/bin/phpunit tests/Feature/Loyalty` (per file during development) | 0 | 29 tests OK; the concurrency tests ran against real MariaDB with a second connection |
| 2 | Full suite, first run with all Phase 10 code | 1 | 616 passed, **1 failure**: `CampaignManagementTest` still asserted that the loyalty offer type was refused (Phase 09 behaviour). Updated to the approved Phase 10 behaviour (ADR-0020 §17). Afterwards, a lazy-loading violation on the Loyalty overview (eager-load `rewards.item`) and a missing plan check on draft programmes were fixed. |
| 3 | Full suite, seed 1796733707, final code | 1 | 615 passed, **2 failures** (`CustomerVisitTest`, HTTP 419 instead of 403/404). **Cause: my own mistake in the test environment, not the code** — `php artisan config:cache` (row 13) ran in parallel for a few seconds, so those two tests loaded the cached local configuration (CSRF active). The cache was cleared at once; `bootstrap/cache` holds no config file. The dev database was checked and is unchanged. |
| 4 | `php vendor/bin/phpunit tests/Feature/Customer/CustomerVisitTest.php`, then full suite, seed 1796733881, **final code**, nothing else running | 0 | 5 tests OK; then **OK (617 tests, 8,341 assertions)**, 2 min 37 s |
| 5 | `vendor/bin/pint --test` | 0 | passed |
| 6 | `composer validate --strict` | 0 | valid |
| 7 | `composer audit --locked` | 0 | no advisories |
| 8 | `npm audit --omit=dev` | 0 | 0 vulnerabilities |
| 9 | `npm run build` | 0 | OK |
| 10 | `git diff 96dccbf -- composer.json composer.lock package.json package-lock.json` | 0 | no changes |
| 11 | Throwaway DB: `migrate:fresh --seed --force`, then `db:seed --force` again | 0 | 44 migrations; seeding idempotent |
| 12 | Throwaway DB: `migrate:rollback --step=3 --force`, then `migrate --force` | 0 | the 3 Phase 10 migrations reverted and re-applied; 9 `loyalty_*` tables afterwards; database dropped |
| 13 | `php artisan route:cache`, `config:cache`, `schedule:list`, `optimize:clear` | 0 | both cache; `loyalty:expire-points` hourly, `loyalty:expire-reward-claims` every 5 minutes, `loyalty:reconcile` at 04:10 listed; caches cleared |
| 14 | **Upgrade path:** dev database at the Phase 09 schema with demo data, `migrate` | 0 | 3 pending migrations applied; existing data kept |
| 15 | Playwright walkthrough (desktop 1366×860 at 2×; iPhone 13 in Swahili and English) | 0 | 11 screenshots; points awarded, a reward claimed on the phone and redeemed at the counter; no console or HTTP errors |

**Not run here:**
- MySQL 8.0 and PHP 8.4. The CI matrix runs them after push (including the lock-wait concurrency tests).
- A production-like host and a real queue worker on cPanel.

## New test classes (29 tests)
| Class | Tests | Covers |
|---|---|---|
| `LoyaltyEarningTest` | 7 | **Points = floor(amount paid ÷ spend unit) × rate** in integer cents (TZS 199.99 → 1 point, 99.99 → none); minimum spend; **welcome bonus** once; **stamps** per visit, at most one stamp visit per branch per day; **birthday bonus** once a year in the window (30-day rule); **duplicate receipts and retries never earn twice**; paused, archived, restricted plan and blocked customer never earn; **visit reversal** takes back earning and bonuses and is refused when the units are spent (no negative balance). |
| `LoyaltyLedgerTest` | 6 | **Earliest-expiry-first** allocation with allocation rows; **expiry of unused units only**, once per lot (a second expiry refused by the database); due lots expire before a spend; **adjustments** audited, bounded, idempotent, never negative, `loyalty.adjust` only; **immutable** transactions; **reconciliation** reports a tampered balance, exit 1, audit entry, no repair. |
| `LoyaltyRewardTest` | 6 | Claim deducts and issues a **single-use voucher** (code only hashed/encrypted in the database, idempotent double tap, redeem once, replay idempotent); balance, stock, per-customer limit, status and membership checks; paused allows claims, **restricted stops claims but honours issued vouchers**; **redemption only at programme branches within staff scope**; **void, voucher expiry and redemption reversal refund** to the original lots, reversal limited to 7 days; refund of an expired share gets a new 30-day lot. |
| `LoyaltyIntegrationTest` | 7 | Owner builds, starts and manages a programme through the screens (plan gate, policy); cashier awards through Livewire and the JSON endpoint (409 duplicate receipt); staff redeem, reverse, adjust and void through the screens; customer joins, claims and sees the voucher on the portal (form tokens, Origin, owner-only voucher page); **loyalty QR code** and **members-only offers**; **export and erasure** (forfeit, close); **another restaurant** cannot reach accounts, rewards or codes (404). |
| `LoyaltyConcurrencyTest` | 3 | Real MariaDB with committed data and a second connection: **two claims at once cannot overdraw** (the claim waits for the customer, account and lot locks, 1205; serialised, the second is refused; CHECKs refuse negative balance and lot values written directly); **a voucher is used once even at two tills**; **expiry waits for a claim in progress** and never expires spent units. |

Changed existing tests: `CampaignManagementTest` (the loyalty offer type now publishes), `SecurityBoundaryTest`
(six customer loyalty routes and their limiters). `TranslationCoverageTest` passes with the 223 new Swahili strings.

## Acceptance criteria
| Criterion | Evidence |
|---|---|
| Points/stamps earned correctly | `LoyaltyEarningTest` (rounding, minimum, bonuses, stamps) |
| Duplicate receipts blocked | `LoyaltyEarningTest::test_duplicate_receipts_and_retries_never_earn_twice`, `LoyaltyIntegrationTest` (409) |
| No negative balance | CHECKs, `LoyaltyLedgerTest` adjustments, `LoyaltyEarningTest` reversal, `LoyaltyConcurrencyTest` |
| Expiry only unused units | `LoyaltyLedgerTest::test_expiry_removes_only_unused_units_and_runs_once_per_lot`, `LoyaltyConcurrencyTest` |
| Concurrent claims safe | `LoyaltyConcurrencyTest::test_two_claims_at_once_cannot_overdraw_the_balance` |
| Reward voucher single-use | `LoyaltyRewardTest`, `LoyaltyConcurrencyTest::test_a_reward_voucher_is_used_once_even_at_two_tills` |
| Reversal and reconciliation | `LoyaltyRewardTest` (void/expiry/reversal refunds), `LoyaltyEarningTest` (visit reversal), `LoyaltyLedgerTest` (reconcile); every reward/ledger test ends with an empty reconciliation |
| Branch and tenant isolation | `LoyaltyRewardTest::test_redemption_only_at_programme_branches_within_staff_scope`, `LoyaltyIntegrationTest::test_another_restaurant_cannot_reach_accounts_rewards_or_codes` |
