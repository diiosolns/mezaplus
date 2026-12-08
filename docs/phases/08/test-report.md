# Phase 08 test report

## Environment
- Ubuntu 24.04 container, PHP 8.3.6 with GD, Node 22.23 / npm 10.9.
- MariaDB 10.11.14 (local), with these databases:
  - `mezaplus_testing` for the test suite;
  - a throwaway database for the clean install, idempotent seeding and rollback (dropped afterwards);
  - the same throwaway database loaded with a copy of the dev data for the upgrade path (dropped afterwards);
  - `mezaplus` for local development: Phase 07 demo data upgraded in place, plus 3 demo campaigns, 3 vouchers and
    2 redemptions for the screenshots.
- Chromium and Playwright for the UI walkthrough.
- Date: 2026-12-08.

## Commands and results
| # | Command | Exit | Result |
|---|---|---|---|
| 1 | Baseline on `0a04eb4` before any Phase 08 change | 0 | OK (509 tests, 6589 assertions) |
| 2 | `PAO_DISABLE=1 php vendor/bin/phpunit --order-by=random` (MariaDB), seed 1796710804 | 0 | OK (541 tests, 7034 assertions) |
| 3 | same, seed 1796711361, after all view and documentation changes | 2 | 540 passed, **1 error**: Phase 07 `QrExportTest::test_the_branch_sheet_prints_every_active_table_code_and_each_decodes` — the QR decoder failed on one cropped sheet cell ("Error locator degree does not match number of roots"). Intermittent: 15 isolated reruns passed. The cells are rasterised at 150 dpi; the test now renders the sheet at 300 dpi (test-only change, separate commit). |
| 4 | `php vendor/bin/phpunit tests/Feature/Qr/QrExportTest.php` 25 times after that change | 0 | 25 × OK (2 tests, 52 assertions) |
| 5 | same as 2, seed 1796711869, **final code** | 0 | **OK (541 tests, 7034 assertions)** |
| 6 | `php vendor/bin/phpunit tests/Feature/Campaign` | 0 | OK (32 tests); the concurrency tests ran against real MariaDB with a second connection |
| 7 | `vendor/bin/pint --test` | 0 | passed |
| 8 | `composer validate --strict` | 0 | valid |
| 9 | `composer audit --abandoned=ignore` | 0 | no advisories |
| 10 | `npm audit --omit=dev --audit-level=high` | 0 | 0 vulnerabilities |
| 11 | `npm run build` | 0 | OK |
| 12 | `git diff 0a04eb4 -- composer.json composer.lock package.json package-lock.json` | 0 | no changes |
| 13 | Throwaway DB: `migrate:fresh --seed --force`, then `db:seed --force` again | 0 | 38 migrations; seeding idempotent; `campaigns.enabled`, `campaigns.limit`, `coupons.enabled` present on all 3 plans |
| 14 | Throwaway DB: `migrate:rollback --step=3 --force`, then `migrate --force` | 0 | the 3 Phase 08 migrations reverted and re-applied |
| 15 | **Upgrade path:** copy of the dev database at the Phase 07 schema (3 restaurants, 14 QR codes, 7 menu items), `migrate --force`, rollback 3, migrate again | 0 | 3 pending migrations applied; data kept; `qr_codes_campaign_fk` created over existing codes |
| 16 | `php artisan route:cache` and `config:cache` (then cleared); `schedule:list` | 0 | both cache; 11 campaign routes; `campaigns:process-schedules` every minute and `campaigns:expire-coupons` every 5 minutes listed |
| 17 | Playwright walkthrough (desktop 1366×860 at 2×; iPhone 13 in Swahili and English) | 0 | 12 screenshots; a real claim → check → redeem in the browser; no console errors |

**Not run here:**
- MySQL 8.0 and PHP 8.4. The CI matrix runs them after push (including the lock-wait concurrency tests).
- A production-like host; redemption on a real till.

## New test classes (32 tests)
| Class | Tests | Covers |
|---|---|---|
| `CouponRedemptionTest` | 15 | **Claim to redemption** with percentage and cap, audit, counters, masked code; engagement events after commit; **duplicate and replayed requests** (same key replays, used voucher 409, key reused for another voucher refused); **expiry** (refused at validate and redeem, job marks expired) and expiry capped by the campaign end; **branch and employee restrictions** (branch not in the campaign, member limited to another branch); **waiter cannot redeem** (403 over HTTP) while cashiers use the JSON endpoints (201, 200 replay, 404, 409, 422); **minimum spend and eligible items** with a branch price override; fixed, free item and BOGO discounts; **stacking** (one non-stackable voucher per receipt); **paused and ended campaigns** honour claimed vouchers but refuse new claims; redemption limit; **reversal** (permission, reason, audit, voucher voided, counter decremented, 7-day window); **restricted subscription** still redeems issued vouchers (and refuses when the policy is off); happy-hour window. |
| `CampaignManagementTest` | 8 | Owner builds a campaign through the Livewire `CampaignBuilder` and publishes it over HTTP (event after commit, audit, pages); **input validation** (types, values, dates, other restaurant's branches and items, windows crossing midnight, quota, validity) and the **database refuses a rule outside the allowlist**; publishing refuses **disabled offer types, the verified audience, review/rating wording (EN and SW)**, a happy hour without windows, a spending offer without a minimum, incomplete BOGO, no quota, no end, no branch; **lifecycle** transitions and refusals, the scheduler starts and ends campaigns; **plan limit** counts scheduled/active/paused, pause keeps the place, end frees it; **settings lock after the first voucher**, quota only rises (also a database CHECK); **permissions, branch scope and isolation** (marketing manager limited to a branch can view but not manage, waiter 403, other restaurant 404, plan without campaigns 403); **banner** public only while published; the free item cannot be deleted. |
| `OfferPortalTest` | 6 | Customer sees the offers banner, lists and opens offers (drafts hidden), **claims over HTTP** (303 to a private page, HttpOnly cookie on `/r/{slug}`), sees the code, "My vouchers", engagement events, and the cashier redeems it (the page then hides the code); **vouchers stay private** (no plain code or token in the database or the audit log, hash and suffix as specified, 404 without or with a wrong token or under another restaurant, staff page shows no full code); **claim protection** (foreign origin and missing origin 403; missing, foreign-nonce, reused and expired tokens 419; quota reached: no form, 409); **one voucher per browser** (same voucher back, tampered cookie ignored) and the **claim rate limit** (429); **paused, ended, restricted** (offers hidden, claimed voucher still shown), other restaurant's offer 404, verified audience disabled; **offer QR code** opens the live offer and the menu after it ends; ended offers cannot get new codes. |
| `CampaignConcurrencyTest` | 3 | Real MariaDB with committed data and a second connection: a **claim waits for the campaign lock** held by another claim (lock wait 1205) and then sees the quota reached; a **redemption waits** for another till holding the campaign → limits → coupon locks and then sees "already used"; the unique key refuses a second redemption row (1062); the same idempotent request twice redeems once and the key cannot be reused. |

Changed existing tests: `SecurityBoundaryTest` (now 11 customer routes; only the claim is POST; it carries
`throttle:offer-claim`) and `QrCodeManagementTest` (a campaign code without an offer is refused on field `campaign`
instead of being a reserved type). `QrExportTest` (Phase 07) renders the branch sheet at 300 dpi instead of 150 to stop
an intermittent decode failure seen in run 3. `TranslationCoverageTest` passes with the 249 new Swahili strings.

Defects the new tests found and that were fixed before review are listed in implementation.md.

## Acceptance criteria → evidence
| Criterion | Tests |
|---|---|
| Claim to redemption works | `CouponRedemptionTest::test_valid_claim_to_redemption_with_percentage_and_cap`, `OfferPortalTest::test_customer_lists_opens_and_claims_an_offer_and_the_cashier_redeems_it` |
| Expiry is enforced | `CouponRedemptionTest::test_expired_vouchers_are_refused_and_the_job_marks_them`, `::test_voucher_expiry_never_passes_the_campaign_end` |
| Limits hold under concurrent MySQL requests | `CampaignConcurrencyTest::test_concurrent_claims_cannot_exceed_the_quota`, `::test_two_tills_cannot_redeem_the_same_voucher`, `CouponRedemptionTest::test_redemption_limit_is_enforced` |
| Duplicate and replayed requests are rejected | `CouponRedemptionTest::test_duplicate_and_replayed_redemptions_are_rejected`, `CampaignConcurrencyTest::test_the_same_request_sent_twice_at_once_redeems_once`, `OfferPortalTest::test_claims_need_this_site_a_fresh_token_and_respect_the_quota` |
| Branch and employee restrictions apply | `CouponRedemptionTest::test_branch_and_employee_restrictions`, `::test_waiter_cannot_redeem_over_http_and_json_endpoints_work_for_cashiers`, `CampaignManagementTest::test_permissions_branch_scope_and_isolation` |
| Minimum spend and eligible items are verified | `CouponRedemptionTest::test_minimum_spend_and_eligible_items_are_verified`, `::test_fixed_free_item_and_bogo_discounts` |
| Vouchers stay private | `OfferPortalTest::test_voucher_codes_are_never_stored_in_plain_text_and_the_page_needs_its_token` |
| Paused and ended campaigns are handled | `CouponRedemptionTest::test_paused_and_ended_campaigns_still_honour_claimed_vouchers`, `OfferPortalTest::test_hidden_offers_paused_ended_restricted_and_verified_only`, `CampaignManagementTest::test_lifecycle_and_schedules` |
| No rewards for reviews | `CampaignManagementTest::test_publishing_checks_offer_types_reviews_and_completeness` |
| Tenant isolation | `CampaignManagementTest::test_permissions_branch_scope_and_isolation`, `CampaignManagementTest::test_settings_are_validated_and_only_approved_rules_exist`, `OfferPortalTest` (other restaurant's offer and voucher 404) |
| Pending Phase 09/10 integration tests are recorded | handover.md, "Pending integration tests" |

## Screenshots (`screenshots/`)
- **Desktop (owner, English):** `campaigns-index`, `campaign-builder`, `campaign-builder-review-blocked`,
  `campaign-show`, `campaign-draft-checklist`, `voucher-check`, `voucher-redeemed`.
- **Mobile (customer, iPhone 13):** `portal-offers-banner-mobile-sw`, `portal-offers-mobile-sw`,
  `portal-offer-mobile-sw`, `portal-voucher-mobile-sw`, `portal-offer-mobile-en`.

The screenshots use fictitious local demo data; the voucher code shown is a demo voucher on a local database.
