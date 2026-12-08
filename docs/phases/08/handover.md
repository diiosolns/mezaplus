# Phase 08 handover

- **Base:** `main` @ `0a04eb4` (Phase 07 merged, PR #7)
- **Branch:** `phase/08-campaigns` (head SHA reported at Gate A and in the PR)
- **Status:** ready for review, not pushed, not merged.

## Completed
- **Campaigns:** percentage (with cap), amount off, free item and buy-one-get-one rewards; standard, happy-hour and
  spend-and-save occasions; eligible items and categories, minimum spend and minimum quantity (allowlisted rules),
  branches, dates and day/time windows in the restaurant timezone, voucher quota, redemption limit, validity,
  priority, stacking, banner. Lifecycle draft → scheduled/active → paused ↔ active → ended → archived, scheduled by a
  job; settings locked after the first voucher; `campaigns.limit`; review and rating wording refused; audit.
- **Customers:** offers list and page on the portal, claim protected by a signed single-use token, nonce cookie,
  Origin check and rate limit; private voucher page and "My vouchers"; offer QR codes; offers banner.
- **Vouchers:** hashed and encrypted 10-character codes; validate (waiters and up) vs redeem (cashiers and up) with
  receipt, amount and qualifying items, server-computed discounts, idempotency, one non-stackable voucher per receipt,
  locks and unique keys; reversal within 7 days with a reason; expiry by job and on every use; issued vouchers stay
  redeemable under a restricted plan.
- **Measurement:** `offer_view`, `coupon_claim`, `coupon_redeem` engagement events.

Details: implementation.md and ADR-0018.

## Dependencies introduced
None.

## Migration and rollback
**Upgrade** (docs/deployment.md, "Upgrading a Phase 07 installation to Phase 08"):
1. Back up the database.
2. Deploy; `php artisan migrate --force` — 3 additive migrations (11 tables, 1 foreign key).
3. `php artisan optimize`; confirm the scheduler and queue cron entries run (campaign schedules every minute, voucher
   expiry every 5 minutes).
4. Do not rotate `APP_KEY` once vouchers exist.

**Rollback:**
- **Code:** redeploy the Phase 07 release; it ignores the new tables (issued vouchers can then not be redeemed).
- **Schema:** only without real data, `php artisan migrate:rollback --step=3`. With real data, restore the backup.

## Local verification
```bash
git checkout phase/08-campaigns
composer install && npm ci && npm run build
php artisan migrate
DB_USERNAME=... DB_PASSWORD=... php vendor/bin/phpunit            # expect OK (541 tests)
php vendor/bin/phpunit tests/Feature/Campaign                      # 32 tests, including real-MySQL concurrency
vendor/bin/pint --test
php artisan serve
```

To try it manually:
1. **Campaigns → New campaign:** "20% off lunch", *Spend and save*, 20%, largest discount 10,000, minimum spend
   15,000, 50 vouchers, an end date; **Save draft**, then **Publish**.
2. On a phone (or a narrow browser), open `/r/{slug}`: the yellow banner shows the offer; open it, **Get my voucher**,
   note the code.
3. **Vouchers:** choose the branch, enter the code, **Check**; enter a receipt number and 32,000; **Redeem** → discount
   6,400. Check the same code again: "already used".
4. **Reverse** the redemption with a reason; the voucher is cancelled.
5. **Pause** and **End now** the campaign; the offer disappears from the portal while claimed vouchers stay valid.

## Known issues and follow-ups
1. **Receipts are checked by staff.** MezaPlus has no POS link; a dishonest cashier could enter a fake receipt.
   Redemptions are attributed, audited and reversible; reports by staff member come with analytics (Phase 11).
2. **Per-person fairness** needs verified customers (Phase 09). Until then the quota is the only hard limit.
3. **`APP_KEY` rotation** would orphan issued vouchers; a key-rotation procedure (re-hashing) is a Phase 12 item if
   ever needed.
4. **Branch prices only:** discounts on items use the item's branch price, not sizes or add-ons.
5. **Inherited:** no page Content-Security-Policy yet; trusted proxies to configure for production (rate limits use
   the client IP); PDPA compliance check before launch (now also covering the vouchers cookie); owner MFA in Phase 12;
   merged remote branches `phase/01`–`phase/07` still to be deleted in the GitHub UI.

## Pending integration tests (need Phases 09–10)
These cannot be written yet because the identity and loyalty modules do not exist. Each is a required test for the
phase named:
| Phase | Test |
|---|---|
| 09 | A verified-audience offer is refused to an anonymous visitor and accepted after phone or email verification. |
| 09 | `campaign_limits.per_customer_limit` holds for one verified customer across browsers and devices, also under concurrent claims (real MySQL). |
| 09 | Welcome, returning-customer and birthday offers select the right verified customers and are enabled in the builder. |
| 09 | A claim by a verified customer sets `coupons.customer_id`; a redemption sets `coupon_redemptions.customer_id`; both FKs refuse another restaurant's customer. |
| 09 | A redemption with a verified customer records a verified visit (`customer_visits`) exactly once, including on an idempotent replay. |
| 09 | Withdrawing marketing consent hides identity-based offers without invalidating issued vouchers. |
| 10 | Loyalty offers (`offer_type = loyalty`) and loyalty QR codes; a voucher redemption does or does not earn points according to the programme, never twice on replay or reversal. |
| 10 | Reversing a redemption that earned points reverses those points in the ledger. |

## Phase 09 (Customer identity, verification and verified visits) prerequisites (not implemented)
SRS §06 (identity, consent), §07.7 (`customers`, `customer_consents`, `customer_visits`,
`customer_verification_challenges`), §08 (`customers.view/manage/export`), §09.3
(`POST /r/{tenant}/customer/verify/request`, `/verify/confirm`), §10 (`CustomerService`,
`CustomerVerificationService`), §13 (`CleanupExpiredVerificationCodesJob` hourly). Roadmap gate: "Verification,
consent, visits; verified customer registration."

- **Merge:** Phase 08 merged to `main`, CI green on MySQL 8.0 and MariaDB 10.11.
- **Tables (additive):** `customers` (tenant-specific; phone/email verified timestamps, birthday, status),
  `customer_consents` (policy version, grant, withdrawal; marketing separate from browsing), `customer_visits`
  (branch, `verified_by`, receipt reference, purchase amount), `customer_verification_challenges` (`code_hash`,
  attempts, expiry). Then add the composite `(tenant_id, customer_id)` foreign keys that were left without FK on
  `visitor_sessions`, `qr_scan_events`, `engagement_events`, `coupons` and `coupon_redemptions` (set null or restrict —
  owner decision), keeping existing anonymous rows valid.
- **Portal POST routes:** verification request/confirm are POSTs on the session-less `portal` group. Reuse the Phase 08
  pattern (signed single-use form token bound to a nonce cookie, Origin check, dedicated rate limiter) or propose a
  session for verified customers — owner decision. Update `SecurityBoundaryTest` deliberately.
- **Verification channel:** sending SMS or email codes is a live external message and needs separate owner approval
  and a provider (SMS provider is an open decision). Codes must be random, stored as a hash, rate-limited per
  destination and IP, limited in attempts and expiring; challenges cleaned up hourly.
- **Campaign integration:** enable `CampaignAudience::Verified` and the identity-based `OfferType`s
  (`OfferType::isEnabled()`), enforce `per_customer_limit` inside `CouponIssuanceService::claim()` under the existing
  campaign → limits lock (lock the customer row too, in a fixed order), pass the customer to
  `CampaignEligibilityService::evaluate()`, and write `customer_id` on coupons and redemptions. Keep anonymous claims
  for `anyone` offers unchanged.
- **Verified visits:** a staff-verified visit with receipt reference and amount (SRS §06 "Employee verifies purchase or
  visit") — reuse the receipt normalisation (`receipt_key`) and idempotency pattern of `CouponRedemptionService`.
- **Privacy:** data minimisation (no national IDs), consent records, export and deletion of a customer's data
  (`customers.export`), PDPA 2022 review before launch; never link visitors across restaurants.
- **Owner decisions needed:** verification channel(s) and provider; session or token protection for customer POSTs;
  whether verifying links past anonymous vouchers of the same browser to the customer; customer data retention;
  whether `customer_id` foreign keys restrict or null on customer deletion.
