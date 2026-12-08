# Phase 10: Points, visit stamps and rewards

Implements MezaPlus Phase 10 per SRS v1.0 §06, §07.7, §08–§13 (loyalty parts). Base: `main` @ `96dccbf`.
Decisions, state machines, invariants and lock order are recorded in ADR-0020 (owner approved all 20).

## Summary
- **Programmes:** one live programme per restaurant (unique generated `live_marker`), **points** (TZS spend unit ×
  rate, minimum spend) or **visit stamps**; welcome and birthday bonuses; optional expiry; programme branches;
  draft → active ↔ paused → archived; plan features `loyalty.points.enabled` / `loyalty.visits.enabled`.
- **Earning:** only from verified, recorded visits (Phase 09), in the visit's transaction; deterministic integer-cent
  rounding down; unique idempotency keys per source; receipt unique per branch; award form by visit code or
  membership number (`PointsAwardForm`). Visit reversal reverses the earning, refused when already spent.
- **Ledger:** immutable signed `loyalty_transactions`, summary balances written only by `LoyaltyLedgerService`,
  point lots with earliest-expiry-first allocations, CHECKs against negative balances and double expiry, expiry of
  unused units only, report-only reconciliation (`loyalty:reconcile` + daily job).
- **Rewards:** free item / amount / percentage; claims check the balance and deduct atomically (lock order customer →
  reward → account → claim → lots) and issue a hashed + encrypted 10-character voucher shown only to its owner; staff
  redeem once with the receipt (`RewardRedeemer`), also while restricted; void, voucher expiry and redemption
  reversal refund to the original lots; adjustments audited with a reason; no direct balance editing; no transfers.
- **Staff UI:** Loyalty overview, `LoyaltyProgramBuilder`, reward forms, member page (adjust, void), award and redeem
  screens; earning shown on **Visits**.
- **Portal:** loyalty landing and rewards, join, claim, *My loyalty*, private voucher page.
- **Integration:** loyalty QR codes, members-only loyalty offers, data export and erasure (forfeit), engagement
  events after commit; jobs: expiry hourly, voucher expiry every 5 minutes, reconciliation daily.
- **Schema:** 3 additive migrations — 9 new tables, no existing table changed. No new dependencies.

## Evidence
- `phpunit`: **OK (617 tests, 8,341 assertions)** on MariaDB 10.11, random order (29 new tests, including
  real-MariaDB lock-wait concurrency tests with a second connection).
- Earlier runs: 1 failure from a Phase 09 assertion (loyalty offers refused), updated to the approved behaviour; one
  run with 2 CSRF (419) failures caused by running `config:cache` in parallel with the suite (environment mistake,
  not code); the clean final run is above.
- Pint clean; `composer validate --strict` OK; Composer and npm audits clean; `npm run build` OK; lockfiles unchanged.
- Throwaway DB: fresh migrate, seeding twice, rollback of the 3 migrations and re-apply; dev data upgraded from the
  Phase 09 schema.
- `route:cache`, `config:cache` OK; the 3 new jobs in `schedule:list`.
- Screenshots: `docs/phases/10/screenshots/` (11). Full report: `docs/phases/10/test-report.md`.

## Upgrade note
Back up the database and `APP_KEY`; deploy; `php artisan migrate --force`; `php artisan optimize`; keep the
scheduler and queue crons. No seeder run needed.

## SRS deviations for review (ADR-0020)
1. Extra columns on programmes, rewards, accounts, transactions, lots, claims and redemptions (public ids, bonuses,
   minimum spend, stock and limits, idempotency keys, balance-after, reversal links, voucher code columns).
2. Transaction types `earn`, `bonus`, `adjust`, `claim`, `refund`, `reverse`, `expire`, `forfeit`.
3. Extra routes: programme lifecycle, reward forms/status/image, member page, claim void, redemption reversal, award
   and redeem pages, portal join and voucher page.
4. Loyalty offers require marketing consent like other personal offers (implementation choice, ADR-0020 §17).

## Risks
- Earning honesty depends on staff checking receipts (attributed, audited, reversible).
- Without the queue cron, expiry and voucher refunds are delayed (expired units are still unusable).
- Rotating `APP_KEY` makes voucher codes unreadable.
- MySQL 8.0 / PHP 8.4 are covered by CI only.

## Not included
- Tiers, cashback, transfers; analytics, reports and feedback (Phase 11; prerequisites in
  `docs/phases/10/handover.md`).
- No deployment, no messages to customers, no charges.

🤖 Generated with [Claude Code](https://claude.com/claude-code)

https://claude.ai/code/session_011mrd7brQZL2ovXrDYbacDT
