# Phase 04 plan: Subscription plans, billing and features

- **SRS:** §02 (EnsureSubscriptionActive, EnsureFeatureEnabled), §03 (plans and billing), §07.1 (plans, features,
  subscriptions, invoices, payments), §08 (subscription and platform billing permissions), §09 (routes), §10
  (SubscriptionService, FeatureAccessService), §11.3 (proposed plans), §12 (security), §13 (scheduled jobs).
- **Base:** `main` @ `20de7dc9f6b007d212cb272d89c1081bd29165db` (Phase 03 merged, PR #3).
- **Branch:** `phase/04-billing`.
- **Decisions:** the owner approved all 16 recommendations on 2026-12-07. They are recorded in
  [ADR-0014](../../decisions/ADR-0014-subscriptions-billing-and-features.md).

## Scope
1. **Schema (additive):** `subscription_plans`, `subscription_plan_prices`, `features`, `plan_features`, `tenant_subscriptions`,
   `invoices`, `invoice_items`, `payments` (4 migrations).
2. **Catalogue:** 13 features (`config/features.php`) and the SRS proposed plans, seeded idempotently
   (`BillingCatalogSeeder`, part of `ProductionSeeder`); 4 platform permissions.
3. **Services:** `SubscriptionService` (lifecycle), `FeatureAccessService` (features, limits, `reserve()` quota
   gate), `InvoiceService`, `PaymentService` (manual), `PlanCatalogService`, `SubscriptionNotifier`.
4. **Middleware:** `subscription.active`, `feature:`; registered for Livewire update requests.
5. **Lifecycle:** trial, active, grace, restricted; renew, cancel/resume, upgrade (pro-rated), downgrade (period
   end), platform plan change and extension; onboarding starts a trial or paid subscription on the chosen plan.
6. **Quotas:** branches and employees (open invitations count) checked under a restaurant row lock.
7. **Jobs and events:** hourly `ProcessSubscriptionsJob`, daily `SendSubscriptionRemindersJob`;
   `SubscriptionChanged`, `SubscriptionExpired`; commands `mezaplus:billing:backfill`, `mezaplus:billing:process`.
8. **UI (EN/SW):**
   - Platform: Plans with the Livewire `SubscriptionPlanBuilder`; Subscriptions; Invoices; Payments; payment
     instructions in Settings; a subscription card and plan choice on restaurants.
   - Restaurant: Subscription page, invoice page with payment notice, restriction banner.
   - Public: `/pricing` from live plans; plan choice on `/register`.
9. **Tests:** lifecycle and dates, plan changes and proration, invoices and payments (duplicates, idempotency,
   rejection), quotas and features, concurrency (second connection), authorization (tenant and platform roles,
   cross-tenant), onboarding with plans.
10. **Docs:** ADR-0014, the reference docs, the admin guide (platform and restaurant owner) and the phase records.

## Out of scope
- A payment gateway or any automatic/live charge (Snippe proposed; sandbox first, separate approval).
- VAT/TRA rules beyond a configurable rate (0 by default).
- Billing cycles other than monthly (the columns allow them later).
- Usage counters for menu items, QR codes and campaigns (registered by Phases 06–08).
- Restaurant profiles, branding, branches and tables (Phase 05).

## Risks
- **Double charging or double application of a payment.** Mitigation: unique reference per method among
  non-rejected payments, idempotency keys, row locks (subscription, then invoice), tests with a second connection.
- **Locking out restaurants wrongly.** Mitigation: status computed from dates with a 7-day grace; recovery screens
  stay reachable; paying restores access at once; restriction never deletes data.
- **Quota races.** Mitigation: `reserve()` locks the restaurant row inside the caller's transaction.
- **Existing restaurants on upgrade.** Mitigation: `mezaplus:billing:backfill` (dry-run first, idempotent), tested
  on Phase 03 data.
- **Unvalidated prices and tax.** Mitigation: prices are seed data editable in the plan builder, labelled proposed;
  tax rate 0 until the owner decides.
