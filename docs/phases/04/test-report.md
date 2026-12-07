# Phase 04 test report

## Environment
- Ubuntu 24.04 container, PHP 8.3.6, Composer 2.8.12, Node 22.23 / npm 10.
- MariaDB 10.11.14 (local), with these databases:
  - `mezaplus_testing` for the test suite;
  - a throwaway database for the clean-install and rollback checks (dropped afterwards);
  - `mezaplus` for local development: the Phase 03 demo data, upgraded in place, plus Phase 04 demo data for the
    screenshots.
- Chromium and Playwright for the UI walkthrough.
- Date: 2026-12-07.

## Commands and results
| # | Command | Exit | Result |
|---|---|---|---|
| 1 | `PAO_DISABLE=1 php vendor/bin/phpunit --order-by=random` (DB_HOST=127.0.0.1, MariaDB), seed 1796648208 | 0 | OK (394 tests, 3039 assertions) — after the last code changes, before the seeding test was added |
| 2 | same, seed 1796648383, after adding `TenancySchemaTest::test_billing_catalogue_seeding_is_idempotent_and_keeps_platform_edits` (final code) | 0 | **OK (395 tests, 3043 assertions)** |
| 3 | `vendor/bin/pint --test` | 0 | passed |
| 4 | `composer validate --strict` | 0 | valid |
| 5 | `composer audit` | 0 | no advisories |
| 6 | `npm audit --omit=dev` | 0 | 0 vulnerabilities |
| 7 | `npm run build` | 0 | CSS 1,024.85 kB / 147.25 kB gzip; JS 206.38 kB / 61.48 kB gzip (unchanged from Phase 03) |
| 8 | `git diff composer.lock package-lock.json` | 0 | no changes (no dependency added, upgraded or downgraded) |
| 9 | Throwaway DB: `migrate --force`, `db:seed --force` twice | 0 | 23 migrations; 3 plans, 13 features, 39 plan features, 3 prices (TZS 20,000 / 50,000 / 100,000); second seed changed nothing |
| 10 | Throwaway DB: `migrate:rollback --step=4 --force`, then `migrate --force` | 0 | the 4 Phase 04 migrations reverted and re-applied cleanly |
| 11 | **Upgrade path** on the Phase 03 dev database: `migrate`, `db:seed`, `mezaplus:billing:backfill --dry-run`, `mezaplus:billing:backfill`, backfill again | 0 | dry-run listed the restaurants without a subscription; apply gave each a 14-day trial on Business; the re-run reported nothing to do; restaurant and user counts unchanged |
| 12 | `php artisan schedule:list` | 0 | `billing:process-subscriptions` hourly, `billing:send-reminders` daily 08:00 |
| 13 | `php artisan route:cache` and `config:cache` (then cleared) | 0 | both cache (no closures); 90 application routes |
| 14 | Playwright walkthrough (desktop 1280×900; mobile 390×844 in Swahili) | 0 | 17 screenshots in `screenshots/` |

**Not run here:**
- MySQL 8.0 and PHP 8.4. The CI matrix runs them after push.
- Real SMTP (log and array mailers only); no payment gateway exists, so no charge of any kind was made.

## New test classes (Billing, 50 tests)
| Class | Tests | Covers |
|---|---|---|
| `SubscriptionLifecycleTest` | 10 | 14-day trial on the default plan at registration; chosen plan and paid start; renewal extends from the old end without a gap; **active → grace → restricted → paid → active**; recovery pages reachable while restricted; public menu visibility policy; configurable grace; cancellation at period end without grace, and resume; reminders once each and owner notified on restriction; backfill command (dry-run, apply, idempotent). |
| `PlanChangeTest` | 8 | Trial switch keeps trial dates; **upgrade invoice with pro-rated credit**, switch on payment; downgrade scheduled and applied by the job; over-limit after downgrade keeps data, blocks additions; limit warnings; upgrade refused while partly paid; HTTP owner vs non-owner; voided renewal re-issued after a plan choice. |
| `InvoicePaymentTest` | 11 | Totals, tax and numbering; invoices are snapshots; one open invoice per subscription (service and database); cross-tenant links rejected by the database; notice → confirmation; partial payments and over-payment refused; **duplicate references** per method, reusable after rejection; **idempotency key**; platform-recorded payment restores access; voiding rejects pending notices; invoice pages for restaurant and platform. |
| `QuotaAndFeatureTest` | 7 | Seeded SRS feature codes and plans; **branch limit** on create and reactivation; **employee limit** counts active members and open invitations, not owners; limit edits apply immediately; restricted restaurants refused; error names the limit; `feature:` middleware and navigation. |
| `BillingConcurrencyTest` | 4 | Second InnoDB connection: `reserve()` outside a transaction refused; **concurrent branch creation cannot pass the limit**; a payment waits for the subscription lock and cannot double-pay; the database rejects a duplicate reference even without the service check. |
| `BillingAuthorizationTest` | 7 | Staff without `subscription.view` refused; owner page and navigation; **another restaurant's invoice → 404**; platform roles (Support read-only, Administrator billing, Owner plans) and non-platform users; plan builder for the platform Owner only (Livewire re-checks on save); payment instructions; platform subscription actions. |
| `OnboardingPlanTest` | 3 | Registration lists public plans and honours the choice; hidden, archived or unknown plans and paid start refused for self-service; platform creates restaurants on any active plan, trial or paid. |

Changed: `Database\TenancySchemaTest` (permission count 56 → 60; new catalogue seeding test),
`Marketing\MarketingPagesTest` (pricing reads live plans), `TestCase` (seeds the billing catalogue; registration
helper passes plan and start).

## Acceptance criteria → evidence
| Criterion | Tests |
|---|---|
| Plans and features, plan builder | `QuotaAndFeatureTest::test_seeded_srs_feature_codes_and_plans`, `BillingAuthorizationTest::test_plan_builder_…`, `TenancySchemaTest::test_billing_catalogue_…` |
| Trial, renewal, grace, restriction, recovery | `SubscriptionLifecycleTest` |
| Upgrade/downgrade, proration | `PlanChangeTest` |
| Invoices and manual payments, no double payment | `InvoicePaymentTest`, `BillingConcurrencyTest` |
| Limits enforced, no data deleted | `QuotaAndFeatureTest`, `PlanChangeTest::test_over_limit_after_downgrade_…`, `BillingConcurrencyTest::test_concurrent_branch_creation_…` |
| Middleware (HTTP and Livewire) | `SubscriptionLifecycleTest::test_unpaid_…`, `QuotaAndFeatureTest::test_feature_middleware_and_navigation` |
| Authorization and tenant isolation | `BillingAuthorizationTest` |
| Onboarding with plans | `OnboardingPlanTest`, `SubscriptionLifecycleTest::test_registration_starts_…` |

## Screenshots (`screenshots/`)
- **Public:** `pricing-live-plans`, `register-plan-select`.
- **Restaurant owner:** `tenant-subscription-trial`, `tenant-invoice-pay`, `tenant-invoice-notice-sent`,
  `tenant-restricted-redirect`, `tenant-restricted-recovery-branches`, `tenant-subscription-mobile` (Swahili, 390 px).
- **Platform:** `platform-plans`, `platform-plan-builder`, `platform-plan-builder-validation`,
  `platform-payments-pending`, `platform-subscriptions`, `platform-subscription-show`, `platform-invoices`,
  `platform-settings-payment-instructions`, `platform-invoice-support-readonly` (Support role).

The screenshots use fictitious local demo data (`demo.test` and `local.test` addresses); payment references are invented.
