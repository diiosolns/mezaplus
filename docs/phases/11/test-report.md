# Phase 11 test report

## Environment
- Ubuntu 24.04 container, PHP 8.3.6, Node 22.23 / npm 10.9.
- MariaDB 10.11.14 (local), with these databases:
  - `mezaplus_testing` for the test suite;
  - a throwaway database `mz11_scratch` for the clean install, idempotent seeding and rollback (dropped afterwards);
  - `mezaplus` for local development: Phase 10 demo data upgraded in place with `migrate`, plus fictitious traffic
    (30 days of scans and views), feedback, review links, a support ticket and an announcement for the screenshots.
- No real mail or SMS was sent (mailer `log`); no external service was called.
- Chromium and Playwright for the UI walkthrough.
- Date: 2026-12-08.

Test command (rows 3 and 7):
```bash
DB_USERNAME=... DB_PASSWORD=... DB_HOST=127.0.0.1 PAO_DISABLE=1 php vendor/bin/phpunit --order-by=random
```

## Commands and results
| # | Command | Exit | Result |
|---|---|---|---|
| 1 | `php vendor/bin/phpunit tests/Feature/Analytics tests/Feature/Feedback tests/Feature/Platform/PlatformOperationsTest.php` (during development) | 1 → 0 | Failures fixed along the way: a missing import in `OfferController`, DECIMAL values compared as `3.00`, `acrossTenants()` on non-tenant models, `Cache-Control: public` on downloads, an `&apos;` expectation in the XLSX test, a feature toggle cached within one test, and wrong expected texts in the platform tests (flash key, audit action name, task names in `schedule:list`). |
| 2 | Full suite, first run with all Phase 11 code | 1 | Failures in `SecurityBoundaryTest` (new routes not yet listed) and `TranslationCoverageTest` (343 Swahili strings missing); both completed. |
| 3 | Full suite, seed 1796747181 | 0 | OK (658 tests, 9,051 assertions) |
| 4 | Browser walkthrough (row 12), first attempt | — | Found 4 defects, all fixed: **(a)** `analytics:rebuild` on the demo data failed with a duplicate key when a branch had several QR codes/items/categories on one day (one branch row was written per code); **(b)** the feedback form was refused (403) in a real browser because `Referrer-Policy: no-referrer` makes the browser send `Origin: null` (also on the Phase 09–10 account and loyalty form pages); **(c)** the advanced filter dialog was open on page load; **(d)** filled stars were missing from the icon font. Regression tests added for (a) (fails on the old code with error 1062, verified) and (b) (header assertions in `FeedbackTest` and `CustomerVerificationTest`). |
| 5 | `php vendor/bin/phpunit tests/Feature/Analytics tests/Feature/Feedback/FeedbackTest.php tests/Feature/Customer/CustomerVerificationTest.php` | 0 | OK (41 tests, 573 assertions) |
| 6 | `vendor/bin/pint --test` | 1 → 0 | `TranslationCoverageTest.php` needed formatting; fixed with `pint`, then passed; that test file rerun: OK (3 tests) |
| 7 | Full suite, seed 1796748343, **final code** | 0 | **OK (660 tests, 9,062 assertions)**, 4 min 4 s |
| 8 | `composer validate --strict`; `composer audit --locked`; `npm audit --omit=dev` | 0 | valid; no advisories; 0 vulnerabilities |
| 9 | `npm run build` | 0 | OK |
| 10 | `git diff 6ed61cf -- composer.json composer.lock package.json package-lock.json` | 0 | no changes |
| 11 | Throwaway DB: `migrate:fresh --seed --force`, `db:seed --force` again, `migrate:rollback --step=3 --force`, `migrate --force` | 0 | 47 migrations; seeding idempotent; the 3 Phase 11 migrations reverted and re-applied; the 11 new tables present; database dropped |
| 12 | **Upgrade path:** dev database at the Phase 10 schema, `migrate`, `db:seed --class=ProductionSeeder`, `analytics:rebuild` for 32 days | 0 | 3 migrations applied, existing data kept; 96 restaurant days rebuilt (1,851 rows) after fix (a) |
| 13 | Playwright walkthrough (desktop 1366×860 at 2×; iPhone 13 in Swahili and English) | 0 | 19 screenshots; feedback submitted from the phone and shown in the inbox; no console or HTTP errors |
| 14 | `php artisan route:cache`, `config:cache`, `schedule:list`, `optimize:clear` | 0 | both cache; `analytics:hourly` (:07), `analytics:daily` (02:20), `analytics:cleanup-exports` (:37), `feedback:retention` (04:30) listed; caches cleared |
| 15 | CI on PR #13 at `fa698dc` | 1 | MariaDB 10.11/PHP 8.4, Pint and Vite passed; **MySQL 8.0 failed** at migration `2026_12_15_100300`: error 1215, MySQL 8 refuses `ON DELETE CASCADE` on `notification_templates.tenant_id`, the base column of the stored generated `tenant_key` (MariaDB allows it). Changed to `RESTRICT` like the other tenant keys (restaurants are archived, never deleted). |
| 16 | Fresh `migrate` on a throwaway database (dropped), then full suite, final code | 0 | 48 steps done, constraint `RESTRICT`; **OK (660 tests, 9,062 assertions)** |

**Not run here:**
- MySQL 8.0 and PHP 8.4. The CI matrix runs them after push (including the lock-wait concurrency tests).
- Safari and real phones; a production-like host with real scheduler and queue crons; e-mail delivery.
- The account sign-in form in a browser: e-mail sign-in is off without a real mailer (ADR-0019), so fix (b) is
  checked in the browser on the feedback form and by header assertions on the account page.

## New test classes (42 tests)
| Class | Tests | Covers |
|---|---|---|
| `AnalyticsAggregationTest` | 9 | **Figures reconcile with the source tables** without double counting (reversed visits and redemptions, hidden feedback, voucher purchases counted once); **a scan or portal session is never a visit**; **local-day boundaries** in Dar es Salaam; **idempotent reruns** (same rows, emptied when the source is removed); **a branch figure adds up several codes/items** (regression); tenant isolation; the daily job picks up an older day corrected later; hourly job and heartbeat; `analytics:rebuild` range and bad input. |
| `ReportsAndExportsTest` | 10 | Page and permissions; date and plan limits (90 days, 366 days advanced); **branch scope** for limited staff; **CSV formula injection** protection and audit; export permission and plan feature; queued **private** export (requester only, `no-store, private`) and cleanup after 24 h; a queued export fails when access is lost; CSV/XLSX/PDF writers; branch comparison and staff activity. |
| `PortalTrackingTest` | 2 | A category tap is counted once per request and only from this site (beacon); the offer list records one impression per offer shown. |
| `FeedbackTest` | 10 | A guest leaves feedback and sees the review links **whatever the rating** (no gating); the form is protected (token, Origin, `Referrer-Policy: same-origin`), validated and rate-limited; one feedback per browser, branch and day; a signed-in customer gets a reply by e-mail **only when they asked** (none without consent); staff see and moderate feedback only with permission and **in their branches**; review links https-only and managed by settings staff; staff notification can be switched off; erasure and retention keep the rating and remove the person; the feedback QR code opens the form and counts in reports. |
| `FeedbackConcurrencyTest` | 2 | Real MariaDB with a second connection: **the same browser cannot store two feedbacks at once** (the second waits for the lock, 1205, and is then refused); **a rerun replaces the day in one transaction** (a reader never sees a half-written day). |
| `PlatformOperationsTest` | 9 | Each screen needs its platform permission; platform figures keep contracted value and payments apart and hold no customer data; support tickets flow between restaurant and platform and **access is audited**; opening a restaurant is recorded as support access; announcements reach their audience until dismissed; failed jobs retried or deleted only with `platform.jobs.manage` (audited); scheduled tasks report heartbeats and overdue runs; templates render with fallback and never turn placeholders into HTML; the restaurant audit log shows only its own entries to permitted staff. |

Changed existing tests: `SecurityBoundaryTest` (the beacon and feedback routes and limiters), `TenancySchemaTest`
(19 + 48 permission codes), `CustomerVerificationTest` (Referrer-Policy), `BuildsCampaigns::setFeature` (clears the
feature cache), `TranslationCoverageTest` (new test for the metric and notification catalogues).

## Acceptance criteria
| Criterion | Evidence |
|---|---|
| Aggregates reconcile to source data | `AnalyticsAggregationTest::test_figures_reconcile_with_the_source_tables_without_double_counting`, `test_a_branch_figure_adds_up_several_codes_and_items` |
| Reruns idempotent | `test_reruns_are_idempotent_and_pick_up_new_source_rows`, `FeedbackConcurrencyTest` (rerun waits), row 12 |
| Filters/exports scoped | `ReportsAndExportsTest` (branch scope, plan limits, permissions, requester-only files, job re-checks access), `test_each_restaurant_only_gets_its_own_figures` |
| Feedback safe | `FeedbackTest` (tokens, Origin, rate limit, dedupe, moderation and branch scope, consent, retention, no gating), `FeedbackConcurrencyTest` |
| No scan-as-visit | `AnalyticsAggregationTest::test_a_scan_or_portal_session_is_never_a_visit` |
| No misleading revenue | "Verified purchase value" and "Discounts given" only, never added (`ReportsAndExportsTest`, reconciliation test: anonymous voucher purchases are not verified purchases) |
| Platform operations authorized | `PlatformOperationsTest` (permissions per role, audited access, job actions) |
| Scheduled jobs tested | `AnalyticsAggregationTest` (hourly, daily, rebuild), `ReportsAndExportsTest` (export cleanup), `FeedbackTest` (retention), `PlatformOperationsTest` (heartbeat, overdue, `schedule:list`) |
