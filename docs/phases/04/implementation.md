# Phase 04 implementation

Decisions: [ADR-0014](../../decisions/ADR-0014-subscriptions-billing-and-features.md). Base `20de7dc`.

## Schema (4 additive migrations, `2026_12_08_100100`–`100400`)
| Migration | Tables |
|---|---|
| 100100 | `subscription_plans` (code, public/active, trial days, sort), `subscription_plan_prices` (plan × cycle × currency, `DECIMAL(18,2)`), `features` (code, type boolean/limit), `plan_features` (enabled, `usage_limit`, null = unlimited) |
| 100200 | `tenant_subscriptions` (one per tenant: plan, scheduled plan, status, `is_trial`, period/trial/grace dates, cancel flag, reminders sent) |
| 100300 | `invoices` (`MP-YEAR-000001`, period, subtotal/tax/total/amount_paid, status, due/paid/voided), `invoice_items` |
| 100400 | `payments` (amount, method, normalised reference, status, idempotency key; generated column `payments_reference_uq` makes the reference unique per method among non-rejected payments) |

Details: [docs/database/schema.md](../../database/schema.md).

## Code
- **Enums** `app/Enums/Billing`: subscription/invoice/payment status, payment method, billing cycle, feature type,
  invoice item type.
- **Models** `app/Models/Billing`: plan, price, feature, plan feature, subscription, invoice, invoice item, payment
  (tenant models use `BelongsToTenant`; platform reads use `acrossTenants()`).
- **Services** `app/Services/Billing`:
  - `SubscriptionService` — `current`, `effectiveStatus` (from dates; *trialing* needs `is_trial`), `effectivePlan`,
    `startTrial`, `startPaid`, `changePlan` (→ `PlanChangeResult`: switched / invoiced / scheduled / unscheduled),
    `cancel`, `resume`, `renew`, `platformChangePlan`, `extend`, `applyPaidInvoice`, `sync`, `issueRenewalIfDue`.
    Upgrade credit = (total − tax) of the paid invoice for the current period, pro-rated by whole days; trials earn
    none.
  - `InvoiceService` — issue (numbers `MP-YEAR-000001` from one global sequence under a row lock), void, `openFor`.
  - `PaymentService` — `submitNotice`, `record`, `confirm`, `reject`; over-balance and duplicate-reference checks;
    idempotency key; lock order subscription → invoice.
  - `FeatureAccessService` (scoped) — `enabled`, `limit`, `usage`, `remaining`, `summary`, `reserve`,
    `registerCounter`, `limitsOf`, `planFeatures`.
  - `PlanCatalogService` (plan builder saves), `SubscriptionNotifier` (reminders once per kind and period),
    `BillingTenant` (runs work in a tenant's context inside a transaction).
- **Middleware** `EnsureSubscriptionActive` (`subscription.active`), `EnsureFeatureEnabled` (`feature:`); both in
  `bootstrap/app.php` and Livewire persistent middleware.
- **Quotas** in `BranchService` (create, activate) and `EmployeeService` (invite, add, reactivate); controllers and
  `EmployeeTable` turn `QuotaExceeded` / `SubscriptionRestricted` into messages.
- **Onboarding** `TenantRegistrationData::planCode`, `startsPaid()`; `TenantRegistrationService` starts the
  subscription in the same transaction; hidden or inactive plans are refused for self-service.
- **Jobs, events, commands:** `ProcessSubscriptionsJob`, `SendSubscriptionRemindersJob` (`routes/console.php`),
  `SubscriptionChanged`, `SubscriptionExpired` → `NotifyOwnerOfSubscriptionExpiry`,
  `SubscriptionReminderNotification`, `mezaplus:billing:backfill`, `mezaplus:billing:process`.
- **Controllers / Livewire:** `Tenant\SubscriptionController`, `Platform\PlanController`,
  `Platform\BillingController`, `Platform\SubscriptionPlanBuilder` (feature codes with dots are keyed with `__`
  because Livewire nests dotted keys). Route bindings `billingSubscription`, `billingInvoice`, `billingPayment`
  (by `public_id`); `throttle:billing` (10/min) on mutations.
- **Views:** `tenant/subscription/*`, `platform/plans/*`, `platform/billing/*`, `partials/billing/*`,
  `partials/subscription-banner`, pricing and registration updates; ~210 Swahili strings.
- **Navigation:** Plans, Subscriptions (platform), Subscription (restaurant); `NavigationBuilder` supports
  `feature` and multiple `active` patterns.

## Routes
Restaurant: `/app/{tenant}/subscription` (+ renew, plan, cancel, resume, invoices, payment notice). Everything else
in the workspace is in the `subscription.active` group, except recovery routes (employee and branch lists and
deactivation). Platform: `/platform/plans`, `/platform/subscriptions`, `/platform/invoices`, `/platform/payments`,
`/platform/settings/billing`. See [docs/routes.md](../../routes.md).

## Configuration
`config/billing.php` (`BILLING_DEFAULT_PLAN`, `BILLING_TRIAL_DAYS`, `BILLING_GRACE_DAYS`,
`BILLING_RENEWAL_INVOICE_DAYS`, `BILLING_INVOICE_DUE_DAYS`, `BILLING_TAX_RATE`, `BILLING_INVOICE_PREFIX`),
`config/features.php`; platform setting `billing.payment_instructions`. See
[docs/configuration.md](../../configuration.md).

## Dependencies
None added; `composer.lock` and `package-lock.json` unchanged.
