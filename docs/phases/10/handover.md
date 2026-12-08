# Phase 10 handover

- **Base:** `main` @ `96dccbf` (Phase 09 merged and recorded)
- **Branch:** `phase/10-loyalty` (head SHA reported at Gate A and in the PR)
- **Status:** ready for review, not pushed, not merged.

## Completed
- **Programmes:** one live programme per restaurant (database-enforced), points (TZS spend unit × rate, minimum
  spend) or visit stamps (one stamp visit per customer, branch and day), welcome and birthday bonuses, optional expiry,
  programme branches, draft → active ↔ paused → archived; plan features `loyalty.points.enabled` /
  `loyalty.visits.enabled` checked on every save, activation, earning and claim.
- **Earning:** only from verified, recorded visits at programme branches, inside the visit transaction; integer-cent
  rounding down; one earning per visit by unique idempotency keys; receipts unique per branch; automatic join; award
  form by visit code or membership number. Reversing a visit reverses its earning and bonuses, refused when spent.
- **Ledger:** append-only signed transactions, summary balances written only by the ledger service, point lots with
  earliest-expiry-first allocation rows, CHECKs against negative balances and double expiry, expiry of unused units
  only (once per lot), report-only reconciliation (command and daily job).
- **Rewards:** free item / amount / percentage with cap; stock, per-customer limit, validity, image; claims deduct
  at once and issue a hashed and encrypted 10-character voucher; staff redeem once with receipt (restricted plans
  still redeem); void, voucher expiry and redemption reversal refund to the original lots (expired share → new
  30-day lot); audited adjustments.
- **Portal:** loyalty landing and rewards, join, claim, *My loyalty*, private voucher page; account card.
- **Integration:** loyalty QR codes, members-only loyalty offers, data export and erasure, engagement events
  `loyalty_earn`, `reward_claim`, `reward_redeem` (after commit).

Details: implementation.md and ADR-0020 (decisions, state machines, invariants, lock order).

## Dependencies introduced
None.

## Migration and rollback
**Upgrade** (docs/deployment.md, "Upgrading a Phase 09 installation to Phase 10"):
1. Back up the database and `APP_KEY`.
2. Deploy; `php artisan migrate --force` — 3 additive migrations (9 new tables, no existing table changed).
3. No seeder run is needed (permission codes and plan features exist). Check which plans include loyalty.
4. `php artisan optimize`; the scheduler adds 3 jobs (expiry hourly, voucher expiry every 5 minutes, reconciliation
   daily 04:10).

**Rollback:** without real data `php artisan migrate:rollback --step=3`; with real loyalty data restore the backup
(the ledger is the customers' balance record) and redeploy the Phase 09 code.

## Local verification
```bash
git checkout phase/10-loyalty
composer install && npm ci && npm run build
php artisan migrate
DB_USERNAME=... DB_PASSWORD=... php vendor/bin/phpunit            # expect OK (617 tests)
php vendor/bin/phpunit tests/Feature/Loyalty                       # 29 tests, including real-MySQL concurrency
vendor/bin/pint --test
php artisan loyalty:reconcile                                      # exit 0 when every balance matches
php artisan serve
```

To try it manually (a restaurant on Business or Enterprise, a verified test customer from Phase 09):
1. **Loyalty → Create a programme:** points, 1 point per TZS 1,000, welcome bonus 50; **Start programme**; add a
   reward costing 100 points.
2. On the phone, *My account* shows the visit code. **Loyalty → Award points or stamps:** the code, a receipt number
   and TZS 60,000 → 60 + 50 points. The same receipt again → "already recorded".
3. Phone: *Loyalty* → **Get this reward** → the voucher page shows the code; the balance drops by 100.
4. **Loyalty → Redeem a reward:** the code, **Check**, receipt, **Give the reward and mark it used**. Again → used.
5. Member page: **Adjust balance** with a reason; reverse the redemption with a reason; the points return.
6. `php artisan loyalty:reconcile` → no differences.

## Known issues and follow-ups
1. **Till honesty:** earning depends on the cashier checking the receipt (as for Phase 09 visits); every award is
   attributed, audited and reversible.
2. **Queue dependency:** expiry and voucher expiry run as queued jobs; without the queue cron, expiry is still enforced
   at spend time but not recorded, and unused vouchers are not refunded until the queue runs.
3. **Spent units block a visit reversal**; staff cancel a reward or adjust the balance first (by design, ADR-0020 §9).
4. **`APP_KEY` rotation** makes reward voucher codes unreadable and unfindable (same as customer contacts).
5. **No second approver** for adjustments (approved: single `loyalty.adjust` with reason and audit, max 100,000).
6. **Inherited:** no SMS provider; SMTP needed for sign-in; no page CSP; trusted proxies for production; owner MFA in
   Phase 12; merged remote branches `phase/01`–`phase/09` to delete in the GitHub UI.

## Phase 11 (Analytics, Feedback and Platform Operations) prerequisites (not implemented)
SRS §07.5 (`analytics_daily`), §07.8 (`customer_feedback`, `feedback_responses`), §08 (`feedback.view`,
`feedback.respond`, `reports.view`, `reports.export` — the codes already exist in the permission catalogue), §09.2
(`/analytics`, `/feedback`, `/reports`), §09.3 (`GET`/`POST /r/{tenant}/feedback`), §10 (`AnalyticsService::aggregateDaily`,
`FeedbackSubmitted`, `AnalyticsDashboard`, `DashboardMetrics`), §11.2 (reporting with CSV, Excel and PDF exports),
§11.3 (`analytics.advanced`, `reports.export` plan features), §13 (`AggregateAnalyticsJob` hourly,
`GenerateDailyAnalyticsJob` daily). Roadmap gate: "Dashboards, exports, feedback; engagement measurable".

- **Merge:** Phase 10 merged to `main`, CI green on MySQL 8.0 and MariaDB 10.11.
- **Data sources ready:** `qr_scan_events` and `visitor_sessions` (scans, unique visitors), `engagement_events`
  (menu/item/offer views, coupon claims and redemptions, `loyalty_earn`, `reward_claim`, `reward_redeem`),
  `coupons`/`coupon_redemptions` (claims, redemptions, discount amounts), `customers`/`customer_visits` (new verified
  customers, repeat verified visits, purchase amounts), `loyalty_transactions` (units earned, redeemed = `claim`
  minus refunds, expired, outstanding = sum of balances), `loyalty_reward_redemptions` (fulfilment),
  `activity_logs` (employee activity), invoices and payments (billing history).
- **Rules to keep:** scans, unique visitors and verified visits stay distinct; financial impact only from verified
  purchase and discount amounts; reports never show contacts in full without `customers.manage`; aggregates stay per
  restaurant (and per branch within the member's branch scope); erased customers count without personal data.
- **Tables (additive):** `analytics_daily` (unique `(tenant_id, branch_id, metric_date, metric_code,
  dimension_key)`, idempotent re-aggregation per day in the restaurant time zone), `customer_feedback` and
  `feedback_responses` with tenant composite FKs; feedback QR type (`QrCodeType::Feedback`, reserved since Phase 07).
- **Exports:** CSV is possible without new packages; Excel (`.xlsx`) and PDF report exports need a dependency
  decision (the PDF writer from Phase 07 is QR-specific) — an owner decision and ADR before adding packages.
- **Owner decisions needed:** report list and metric definitions per plan (`analytics.advanced`); export formats and
  their packages; feedback moderation (who sees ratings, whether comments can be hidden, verified-only feedback or
  anonymous with rate limits); independent external review links (no incentives for reviews, ADR-0018); retention of
  aggregates; platform operations scope (platform dashboard metrics, job/queue health view, failed jobs, backups
  `DatabaseBackupJob` "hosting dependent").
- **Concurrency/performance:** aggregation jobs must be idempotent and chunked for cPanel (no Redis); the hourly
  job should not lock the ledger tables (read committed data, no `FOR UPDATE`).

## Pending integration tests (Phase 11)
| Test |
|---|
| Daily aggregation is idempotent (running twice gives the same rows) and respects the restaurant time zone. |
| Loyalty report: earned, redeemed (claims minus refunds), expired and outstanding match `loyalty:reconcile` totals. |
| Reports and exports are limited to the member's branches and never cross restaurants. |
| Feedback submission is rate-limited, tenant-bound, and a response needs `feedback.respond`. |
| Exports are refused without `reports.export` or the plan feature. |
