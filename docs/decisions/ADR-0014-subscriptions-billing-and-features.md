# ADR-0014: Subscriptions, manual billing and plan features

- Status: Accepted. The owner approved all 16 Phase 04 decisions on 2026-12-07.
- Scope: SRS §03 (subscription management), §07.1 (billing tables), §09–§11 (routes, services, plan features), §13 (configuration).

## Context

MezaPlus is sold per restaurant per month in TZS (SRS §11.3). Phase 04 adds the commercial layer:
- plans and features;
- one subscription per restaurant;
- invoices and payments;
- plan limits enforced in every module;
- what happens when a restaurant does not pay.

No payment gateway has been approved yet. Snippe is a candidate, but live charges need separate approval. Payment is therefore manual (bank transfer, mobile money or cash), and a platform user confirms it.

## Decision

1. **Plans and features.**
   - Plans, prices and features are database tables (`subscription_plans`, `subscription_plan_prices`, `features`, `plan_features`), edited by the platform owner in the Livewire **SubscriptionPlanBuilder**.
   - Feature codes are exactly those in SRS §11.3. `*.limit` features hold a limit, where `NULL` means unlimited. The other codes are on/off.
   - Starter, Business and Premium are seeded at TZS 20,000, 50,000 and 100,000 with the SRS limits. These prices are **proposals** that the owner may edit (`config/features.php`).
   - The seeder only inserts missing rows; it never overwrites edits.
   - Plans are archived, never deleted.
2. **Trial.**
   - A new restaurant starts a trial on the plan chosen at registration (default Business, `BILLING_DEFAULT_PLAN`).
   - The trial length comes from the plan (`trial_days`, default 14).
   - When the platform creates a restaurant, it may instead start it as active, with the first invoice issued at once.
3. **Cycle.** Billing is monthly only. `billing_cycle` columns allow more cycles later.
4. **Status.**
   - States are `trialing` → `active` → `grace` → `restricted`.
   - The **effective status is computed from the dates on every check** (`SubscriptionService::effectiveStatus`), so access never depends on the scheduler.
   - The hourly job persists transitions, applies scheduled downgrades, issues renewal invoices, and dispatches `SubscriptionExpired` after commit.
   - A restaurant without a subscription counts as restricted (fail closed).
5. **Grace.**
   - Grace lasts 7 days after the period ends (`BILLING_GRACE_DAYS`), with full access and a warning banner.
   - The public menu stays visible during grace and is hidden when restricted (`billing.restricted.*`; Phase 07 applies this).
6. **Restricted.**
   - These stay available:
     - sign-in and the dashboard;
     - the subscription, invoice and payment-notice pages;
     - the employee and branch lists;
     - deactivating employees and branches to get under limits.
   - Every other workspace route redirects to the subscription page (`subscription.active` middleware). Livewire requests get 403. Data is never deleted.
   - Vouchers issued before the restaurant became restricted stay valid and redeemable until their own expiry. New campaigns, vouchers and points are blocked. Phases 08 and 10 enforce this through `billing.restricted.*`.
7. **Renewal.**
   - The renewal invoice is issued 7 days before the end of the period.
   - A payment extends the period from the old end date, with no gap. If the restaurant is already restricted, the new period starts at payment.
   - The owner receives emails 7, 3 and 1 days before the end, when grace starts, and on restriction. Each is sent once per period.
8. **Upgrade.**
   - The restaurant gets an invoice for the new plan's price, minus a credit for the unused days of the last paid period (rounded down to whole TZS).
   - The plan switches, and a new period starts, when the invoice is paid.
   - During a trial, an upgrade (or any plan choice) switches immediately and keeps the trial dates.
9. **Downgrade.**
   - A downgrade is scheduled for the end of the period. The renewal invoice is re-issued for the new plan.
   - Usage above the new limits is never deleted, but new additions are refused.
   - The subscription page warns which limits each plan would exceed.
10. **Cancellation.**
    - Cancellation takes effect at the end of the period, with no refund.
    - The owner can undo it until then.
    - At the end, the restaurant is restricted with no grace period.
11. **Limits.**
    - The employee limit counts active non-owner memberships plus open invitations. Accepting an invitation is not checked again, because the invitation already holds a place.
    - The branch limit counts active branches.
    - `FeatureAccessService::reserve()` is the single quota gate for every module. It runs inside the caller's transaction and locks the `tenants` row `FOR UPDATE`, so two requests can never both take the last place.
    - Later modules register their usage counter with `registerCounter()`.
    - Limit edits apply to all subscribers immediately, and the plan builder warns about this. Price edits apply only to future invoices.
12. **Invoices.**
    - Each invoice is a snapshot: plan code and name, price, currency, cycle, period and tax rate are copied when it is issued.
    - Numbers follow `MP-YYYY-000001` from one global sequence, held in a `platform_settings` row locked `FOR UPDATE`.
    - Each subscription has at most one open invoice, enforced by the unique generated column `invoices_one_open_uq`.
    - Tax is 0% by default (`BILLING_TAX_RATE`) and shown in its own column. Confirmation of VAT treatment is pending.
13. **Payments.**
    - Payments are manual.
    - A member with `subscription.view` submits a payment notice, which starts as pending.
    - A platform Owner or Administrator (`platform.billing.manage`) confirms the notice, or records a payment directly as confirmed.
    - References are normalised (trimmed, upper case, single spaces). A reference is unique per method among non-rejected payments, enforced by the unique generated column `payments_reference_uq`.
    - Each form carries an idempotency key (a ULID), so a double submission returns the first payment.
    - Partial payments are allowed, and the amount can never exceed the balance.
    - When the balance reaches 0 the invoice is paid and access is restored immediately.
    - Reversals are out of scope for this phase.
    - Lock order is always the subscription row, then the invoice row.
14. **Permissions.**
    - New platform permissions:
      - `platform.plans.view` (Owner, Administrator, Support);
      - `platform.plans.manage` (Owner);
      - `platform.billing.view` (Owner, Administrator, Support);
      - `platform.billing.manage` (Owner, Administrator).
    - On the restaurant side, `subscription.view` is held only by the owner under the system roles; a custom role can grant it.
    - `subscription.manage` (choose a plan, renew, cancel) is owner-only.
15. **Upgrade path.** `php artisan mezaplus:billing:backfill` gives every existing restaurant without a subscription a trial on the default plan. It is idempotent.
16. **Pricing page.** The page reads the live, public plans from the database and labels them as proposed TZS pricing. `config/marketing.php` is only a fallback for a database that has not been seeded.

## Consequences

- No money moves through MezaPlus, and nothing is marked paid automatically. A platform user must verify each payment against the bank or mobile money statement.
- Integrating a gateway (Snippe or another) is a **separate, unresolved decision**:
  - it starts in sandbox;
  - live charges need explicit owner approval;
  - signed webhooks would call `PaymentService::record()` with the provider reference as the idempotency key.
- Every module that adds countable things must call `FeatureAccessService::reserve()` in its transaction and register a usage counter. Feature-gated routes use `feature:<code>`.
- Access correctness does not depend on cron. Emails, renewal invoices and stored statuses do, so the scheduler (`schedule:run` every minute) and a queue worker are required in production.
