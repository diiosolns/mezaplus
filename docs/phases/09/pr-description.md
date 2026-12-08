# Phase 09: Customer identity, verification and verified visits

Implements MezaPlus Phase 09 per SRS v1.0 §06, §07.7–§07.8, §09–§13 (customer parts). Base: `main` @ `029eb29`.
Decisions are recorded in ADR-0019 (owner approved all 17).

## Summary
- **Sign-in without passwords:** one-time 6-digit email codes (HMAC-stored, 10 minutes, single use, 5 tries, bound to
  the requesting browser, throttled per address and IP); generic answers prevent account enumeration. SMS is a
  configurable adapter that stays **off**: no SMS provider is integrated until the owner approves one. Email is offered
  only with a real mailer (`log`/`array` refused); codes are never logged.
- **Sessions:** hashed token in an HttpOnly cookie on `/r/{slug}`, one restaurant only, rotated on every sign-in,
  ended on sign-out, block and erasure; account forms protected by signed single-use tokens and an Origin check.
- **Identity:** E.164 phones and lower-case emails, encrypted, found by a per-restaurant HMAC blind index.
- **Privacy:** versioned `service` and `marketing` consents (marketing separate from access; browsing never needs an
  account); birthday month/day only; customer export and deletion; masked contacts for staff without
  `customers.manage`; erasure in place; 24-month retention job and hourly code cleanup; everything audited.
- **Visits:** staff record visits from the customer's rotating visit code with receipt and amount (`visits.record`);
  one visit per receipt and branch, idempotent, reversible within 7 days; a verified redemption records one visit.
  Scans are never visits.
- **Offers:** verified audience, per-customer limit (customer row locked), welcome / returning / birthday / exclusive
  offers for consenting verified customers; customer on vouchers, redemptions, scans and events.
- **Staff UI:** Customers (Livewire `CustomerTable`, customer page) and Visits (Livewire `VisitRecorder`).
- **Schema:** 3 additive migrations — 6 tables and restricting `customer_id` foreign keys on 5 existing tables (after
  an orphan check). No new dependencies.

## Evidence
- `phpunit`: **OK (588 tests, 7,802 assertions)** on MariaDB 10.11, random order (47 new tests, including
  real-MariaDB lock-wait concurrency tests with a second connection).
- The first full run had 4 failures (missing Swahili strings and 3 Phase 08 assertions that identity-based offers were
  still disabled); fixed, then two clean full runs.
- Pint clean; `composer validate --strict` OK; Composer and npm audits clean; `npm run build` OK; lockfiles unchanged.
- Throwaway DB: fresh migrate, seeding twice, rollback of the 3 migrations and re-apply; upgrade of a copy of the dev
  data at the Phase 08 schema.
- `route:cache`, `config:cache` OK; both new jobs in `schedule:list`.
- Screenshots: `docs/phases/09/screenshots/` (11). Full report: `docs/phases/09/test-report.md`.

## Upgrade note
Back up the database **and `APP_KEY`**; configure real SMTP; deploy; `php artisan migrate --force`;
`php artisan db:seed --class=ProductionSeeder --force`; `php artisan optimize`; keep the scheduler cron.
**Never rotate `APP_KEY` once customers exist.**

## SRS deviations for review (ADR-0019)
1. Encrypted contacts with blind indexes instead of plain `phone`/`email`; birthday month and day without year.
2. Extra columns on `customer_visits`, `customer_consents` and `customer_verification_challenges`; new table
   `customer_sessions`; `notification_templates` not created.
3. Customer account at `/r/{slug}/account` instead of `/loyalty/account`; extra privacy routes.
4. New permission `visits.record`.
5. No SMS provider integrated (needs owner approval).

## Risks
- Without SMTP nobody can sign in; verified and personal offers then cannot be claimed.
- Visit honesty depends on staff checking receipts (attributed, audited, reversible).
- Rotating `APP_KEY` makes customers unfindable.
- MySQL 8.0 / PHP 8.4 are covered by CI only.

## Not included
- SMS delivery, marketing messages, loyalty points, stamps and rewards (Phase 10; prerequisites in
  `docs/phases/09/handover.md`), analytics (Phase 11).
- No deployment, no messages to customers, no charges.

🤖 Generated with [Claude Code](https://claude.com/claude-code)

https://claude.ai/code/session_011mrd7brQZL2ovXrDYbacDT
