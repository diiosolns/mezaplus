# Phase 09 test report

## Environment
- Ubuntu 24.04 container, PHP 8.3.6, Node 22.23 / npm 10.9.
- MariaDB 10.11.14 (local), with these databases:
  - `mezaplus_testing` for the test suite;
  - a throwaway database `mz09_scratch` for the clean install, idempotent seeding and rollback (dropped afterwards);
  - a throwaway copy of the dev data at the Phase 08 schema for the upgrade path (dropped afterwards);
  - `mezaplus` for local development: Phase 08 demo data upgraded in place (orphan check passed), plus fictitious
    demo customers, visits and offers for the screenshots.
- No real mail or SMS was sent. Tests use `Notification::fake()` and an SMS test double; the local app uses no
  mailer that delivers.
- Chromium and Playwright for the UI walkthrough.
- Date: 2026-12-08.

Test command (rows 2–4):
```bash
DB_USERNAME=... DB_PASSWORD=... DB_HOST=127.0.0.1 PAO_DISABLE=1 php vendor/bin/phpunit --order-by=random
```

## Commands and results
| # | Command | Exit | Result |
|---|---|---|---|
| 1 | Baseline on `029eb29` before any Phase 09 change | 0 | OK (541 tests, 7034 assertions) |
| 2 | Full suite, seed 1796726997, first run with all Phase 09 code | 1 | 584 passed, **4 failures**: `TranslationCoverageTest` (167 new strings without Swahili); 3 Phase 08 assertions that verified audiences and identity-based offer types were still disabled (`OfferPortalTest`, `CampaignManagementTest`) and that 60 permission rows were seeded (`TenancySchemaTest`, now 61 with `visits.record`). Swahili added; the 3 assertions updated to the approved Phase 09 behaviour. |
| 3 | Full suite, seed 1796727186 | 0 | OK (588 tests, 7802 assertions) |
| 4 | Full suite, seed 1796727681, **final code** (after removing an unused rate limiter and the documentation changes) | 0 | **OK (588 tests, 7802 assertions)**, 2 min 38 s |
| 5 | `php vendor/bin/phpunit tests/Feature/Customer` (per file during development) | 0 | 30 tests OK; the concurrency tests ran against real MariaDB with a second connection |
| 6 | `php vendor/bin/phpunit tests/Unit/ContactIdentityTest.php` | 0 | OK (17 tests) |
| 7 | `vendor/bin/pint --test` | 0 | passed |
| 8 | `composer validate --strict` | 0 | valid |
| 9 | `composer audit --locked` | 0 | no advisories |
| 10 | `npm audit --omit=dev` | 0 | 0 vulnerabilities |
| 11 | `npm run build` | 0 | OK |
| 12 | `git diff 029eb29 -- composer.json composer.lock package.json package-lock.json` | 0 | no changes |
| 13 | Throwaway DB: `migrate:fresh --seed --force`, then `db:seed --force` again | 0 | 41 migrations; seeding idempotent |
| 14 | Throwaway DB: `migrate:rollback --step=3 --force`, then `migrate --force` | 0 | the 3 Phase 09 migrations reverted and re-applied; 9 `*customer_fk` constraints present afterwards |
| 15 | **Upgrade path:** copy of the dev data at the Phase 08 schema, `migrate --force`, rollback 3, migrate again | 0 | 3 pending migrations applied; orphan check passed; data kept |
| 16 | `db:seed --class=ProductionSeeder --force` on the upgraded DB | 0 | `visits.record` given to owner, manager, branch manager, cashier |
| 17 | `php artisan route:cache`, `config:cache`, `schedule:list`, `optimize:clear` | 0 | both cache; `customers:cleanup-verification-codes` hourly and `customers:erase-inactive` at 03:40 listed |
| 18 | Playwright walkthrough (desktop 1366×860 at 2×; iPhone 13 in Swahili and English) | 0 | 11 screenshots; a real visit recorded and a duplicate receipt refused in the browser; no console errors |

**Not run here:**
- MySQL 8.0 and PHP 8.4. The CI matrix runs them after push (including the lock-wait concurrency tests).
- Real SMTP delivery and any SMS delivery (no provider approved; no live messages without separate approval).
- A production-like host.

## New test classes (47 tests)
| Class | Tests | Covers |
|---|---|---|
| `CustomerVerificationTest` | 10 | **Registration and sign-in again** with an email code (consents recorded, notification log masked, no code or address in logs); **session cookie** HttpOnly, path `/r/{slug}`, rotated on each sign-in, ended by sign-out; **generic answers** for unknown, known and blocked addresses (blocked get no code, log `skipped`); **expiry, replay and 5 wrong tries**; **browser binding**; **throttles** per address (60 s, 3 per 10 min) and per IP (429); **restaurant isolation** (a session or code from one restaurant is nobody at another; the same email gives two customers); **email needs a real mailer** (`log`/`array` refused) and **SMS is off** until a provider is configured (test double proves the adapter); **blocking** ends sessions and refuses sign-in; **CSRF**: foreign or missing Origin 403, missing, reused, foreign and expired form tokens 419. |
| `CustomerPrivacyTest` | 6 | **Marketing consent** separate from service, versioned, withdrawn and granted again as new rows; profile name and **birthday set once**; **export** (JSON with contact and consents, signed-in only) and **account deletion** (erased in place, sessions ended, visits and vouchers kept anonymous, notification log emptied); **retention job** and **code/log cleanup**; **staff masking** and permissions (view vs manage vs export, waiter 403); **another restaurant** cannot reach a customer (404). |
| `CustomerVisitTest` | 5 | Cashier records a visit from the **visit code** through Livewire `VisitRecorder` (event, audit); **duplicate receipt** refused per branch (case and spacing ignored), **idempotent retry** returns the first visit; **reversal** frees the receipt, needs `customers.manage`, a reason and 7 days; **branch and restaurant limits**; **scans and portal views are never visits**. |
| `VerifiedOfferTest` | 6 | **Verified offer** refused anonymously and claimed after sign-in; **per-customer limit** across browsers; **welcome, returning and birthday** selection (including the 30-day wait after a birthday change, once per birthday window and again the next year); **consent withdrawal** hides personal offers while issued vouchers stay valid; **redemption by a verified customer** records one visit, also on replay, and the FK refuses another restaurant's customer; **sign-in links the scanning browser** but not earlier vouchers. |
| `CustomerConcurrencyTest` | 3 | Real MariaDB with committed data and a second connection: a claim **waits for the customer lock** held by the customer's other phone and then sees the limit reached (1205 then `customer_limit`); **two tills recording the same receipt** (`T-1` and `t 1`) — the second waits for the first and is then refused as a duplicate; **one code confirmed twice at once** signs in once. |
| `ContactIdentityTest` (unit) | 17 | Phone normalisation (local, international, `00`, spacing; non-mobile Tanzanian and malformed numbers refused), email normalisation, per-restaurant blind index, masks, receipt keys. |

Changed existing tests: `OfferPortalTest` (verified audiences now enabled), `CampaignManagementTest` (only `loyalty`
still refused as an offer type), `TenancySchemaTest` (61 permission rows, 48 tenant codes), `SecurityBoundaryTest`
(customer routes, limiters on every POST, `customer.session`). `TranslationCoverageTest` passes with the 167 new
Swahili strings.

## Acceptance criteria → evidence
| Criterion | Tests |
|---|---|
| Verified registration and login | `CustomerVerificationTest::test_a_customer_registers_with_an_email_code_and_signs_in_again_later`, `::test_the_session_cookie_is_http_only_scoped_rotated_and_ended_by_sign_out` |
| OTP expiry, replay and rate limit | `CustomerVerificationTest::test_codes_expire_work_once_and_die_after_five_wrong_tries`, `::test_code_requests_are_throttled_per_address_and_per_ip`, `::test_the_code_is_bound_to_the_browser_that_asked_for_it`, `CustomerConcurrencyTest::test_one_code_confirmed_twice_at_once_signs_in_once` |
| No account enumeration | `CustomerVerificationTest::test_answers_never_reveal_whether_an_account_exists_and_blocked_customers_get_no_code` |
| Tenant session isolation | `CustomerVerificationTest::test_sessions_and_identities_belong_to_one_restaurant`, `CustomerPrivacyTest::test_another_restaurant_cannot_reach_a_customer`, `CustomerVisitTest::test_visits_are_limited_to_the_members_branches_and_restaurant` |
| Consent withdrawal | `CustomerPrivacyTest::test_marketing_consent_is_separate_versioned_and_withdrawable`, `VerifiedOfferTest::test_withdrawing_consent_hides_personal_offers_but_keeps_issued_vouchers` |
| Duplicate receipt rejection | `CustomerVisitTest::test_a_receipt_counts_once_per_branch_and_retries_are_idempotent`, `CustomerConcurrencyTest::test_two_tills_cannot_record_the_same_receipt` |
| Restricted offers now work | `VerifiedOfferTest::test_a_verified_offer_is_refused_anonymously_and_claimed_after_sign_in`, `::test_welcome_returning_and_birthday_offers_select_the_right_customers` |
| Concurrent per-customer claims cannot bypass limits | `CustomerConcurrencyTest::test_two_phones_of_one_customer_cannot_pass_the_per_customer_limit`, `VerifiedOfferTest::test_the_per_customer_limit_holds_across_browsers` |
| No scans counted as visits | `CustomerVisitTest::test_scans_and_portal_views_are_never_visits` |
| Privacy rights and retention | `CustomerPrivacyTest::test_customers_download_their_data_and_delete_their_account`, `::test_retention_erases_inactive_customers_and_cleans_codes_and_logs`, `::test_staff_see_masked_contacts_unless_they_manage_customers` |
| Provider and privacy decisions documented | ADR-0019, docs/configuration.md, docs/guides/admin-guide.md |
| Phase 08 pending integration tests (Phase 09 rows) | all six covered by `VerifiedOfferTest` and `CustomerConcurrencyTest` |

## Screenshots (`screenshots/`)
- **Mobile (customer, iPhone 13):** `portal-sign-in-mobile-sw`, `portal-verified-offer-signed-out-mobile-en`,
  `portal-personal-offers-mobile-en`, `portal-account-mobile-sw`, `portal-account-mobile-en`.
- **Desktop (owner, English):** `customers-index`, `customer-show`, `visit-recorder`, `visit-recorded`,
  `visit-duplicate-receipt`, `campaign-builder-audience`.

The screenshots use fictitious local demo data.
