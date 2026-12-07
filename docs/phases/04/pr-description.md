# Phase 04: Subscription plans, billing and features

Implements MezaPlus Phase 04 per SRS v1.0 §§02–03, 07.1, 08–13 (billing parts). Base: `main` @ `20de7dc`.
Decisions are recorded in ADR-0014 (owner approved all 16).

## Summary
- **Plans and features:** `subscription_plans`, `subscription_plan_prices`, `features`, `plan_features`; the 13 SRS
  §11.3 feature codes; Starter / Business / Premium seeded at the **proposed** TZS 20,000 / 50,000 / 100,000 a month
  (idempotent, never overwrites edits). Platform → **Plans** with the Livewire `SubscriptionPlanBuilder`.
- **Subscriptions** (`tenant_subscriptions`, `SubscriptionService`):
  - trial (14 days) → active → grace (7 days) → restricted; effective status computed from dates (no cron
    dependence for access), persisted hourly;
  - renew (no gap), cancel at period end and resume, upgrade (pro-rated invoice, switch on payment), downgrade
    (scheduled for period end), platform plan change and extension;
  - onboarding starts the subscription on the chosen plan (trial; paid start for platform-created restaurants).
- **Invoices and manual payments** (`invoices`, `invoice_items`, `payments`):
  - snapshot invoices `MP-YYYY-000001`, one open invoice per subscription (DB-enforced);
  - restaurant payment notices; platform confirm / reject / record / void;
  - references unique per method among non-rejected payments (DB-enforced), idempotency keys, partial payments,
    no over-payment; lock order subscription → invoice; paid invoice restores access immediately.
  - **No payment gateway, no automatic or live charges.**
- **Limits and features:** `FeatureAccessService::reserve()` (tenant row lock) on branch create/activate and
  employee invite/add/reactivate; `subscription.active` and `feature:` middleware (also on Livewire updates);
  restricted restaurants keep the dashboard, subscription, invoices and employee/branch lists to recover; nothing is
  ever deleted.
- **Jobs:** `ProcessSubscriptionsJob` hourly, `SendSubscriptionRemindersJob` daily (7/3/1 days, grace, restriction;
  once each per period); commands `mezaplus:billing:backfill`, `mezaplus:billing:process`.
- **UI (EN/SW):** restaurant Subscription and invoice pages, restriction banner; platform Plans, Subscriptions,
  Invoices, Payments, payment instructions, subscription card on restaurants; plan choice on `/register` and
  platform-created restaurants; `/pricing` from live plans.
- **Permissions:** `platform.plans.view/manage`, `platform.billing.view/manage`; `throttle:billing`; every change
  audited.

## Evidence
- `phpunit`: **OK (395 tests, 3043 assertions)** on MariaDB 10.11 (51 new: 50 billing tests + 1 seeding test), random order.
- Pint clean; `composer validate --strict` OK; Composer and npm audits clean; `npm run build` OK; lockfiles unchanged.
- Throwaway DB: migrate and seed twice (3 plans, 13 features, 39 plan features, idempotent); rolling back the 4
  migrations and re-applying works.
- Upgrade on Phase 03 data: migrate, seed, backfill (dry-run, apply, re-run is a no-op); counts unchanged.
- `schedule:list`, `route:cache`, `config:cache` OK.
- Screenshots: `docs/phases/04/screenshots/` (17). Full report: `docs/phases/04/test-report.md`.

## Upgrade note
After deploying: `php artisan migrate --force`, `php artisan db:seed --class=ProductionSeeder --force`,
`php artisan mezaplus:billing:backfill --dry-run`, then without `--dry-run`. Set payment instructions in
**Platform → Settings**. The scheduler (`schedule:run` every minute) and the queue worker must run.

## For the owner to decide (not blocking)
1. **Pricing:** the seeded prices are unvalidated SRS proposals; edit them in the plan builder.
2. **VAT/TRA:** tax rate 0 (`BILLING_TAX_RATE`) until confirmed.
3. **Payment gateway:** Snippe proposed — sandbox first with owner-supplied credentials; live charges only with
   separate approval.

## SRS deviations for review (ADR-0014)
1. Added columns beyond SRS §07.1 for snapshots, idempotency and DB-enforced uniqueness (generated columns
   `invoices_one_open_uq`, `payments_reference_uq`), `is_trial`, scheduled plan and reminders sent.
2. Statuses `trialing/active/grace/restricted` with a restricted (not suspended) mode; status computed from dates.
3. Payments are manual only; reversals deferred.
4. Middleware aliases `subscription.active` and `feature`.

## Not included
- Payment gateway, PDF/emailed invoices, cycles other than monthly, payment reversals.
- Usage counters for menu items, QR codes and campaigns (Phases 06–08 register them).
- Restaurant profiles, branding, branches and tables (Phase 05; prerequisites in handover.md).
- No deployment, no live messages or charges.

🤖 Generated with [Claude Code](https://claude.com/claude-code)

https://claude.ai/code/session_011mrd7brQZL2ovXrDYbacDT
