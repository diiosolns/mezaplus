# Phase 08: Promotional campaigns, coupons and redemption

Implements MezaPlus Phase 08 per SRS v1.0 §05, §07.6, §08–§13 (campaign and coupon parts). Base: `main` @ `0a04eb4`.
Decisions are recorded in ADR-0018 (owner approved all 19).

## Summary
- **Campaigns:** rewards percentage (with cap), amount off, free item, buy one get one; occasions standard, happy hour
  (day/time windows) and spend-and-save (minimum spend); eligible items/categories, minimum quantity, branches,
  dates, quota, redemption limit, validity, priority, stacking, banner. Identity-based offers (welcome, returning,
  birthday, exclusive, loyalty) visible but disabled until Phases 09–10; random rewards excluded. Rules are
  allowlisted data with a database CHECK; review/rating wording is refused.
- **Lifecycle:** draft → scheduled/active → paused ↔ active → ended → archived, scheduled every minute; settings
  locked after the first voucher (texts, end date and a higher quota stay editable); `campaigns.limit` reserved under
  the restaurant lock; audit `campaign.*`; Livewire `CampaignBuilder`.
- **Customer claims:** offers list and page on the session-less portal; the claim is the portal's only POST,
  protected by a signed single-use 15-minute token bound to a nonce cookie, an Origin check and 10 claims/min per IP.
  The quota is the real limit; one voucher per browser is only a convenience. Private voucher page (`?t=` token stored
  as a hash; `no-store`, `no-referrer`, `noindex`) and "My vouchers".
- **Codes:** 10 Crockford base32 characters, stored as an HMAC hash, an encrypted copy and the last four characters;
  never logged.
- **Validate vs redeem:** waiters validate (read-only); cashiers and up redeem with receipt, amount and qualifying
  items; the server computes the discount in integer cents. Idempotency keys (replay returns the first result), locks
  campaign → limits → coupon, unique redemption per voucher, one non-stackable voucher per receipt. JSON endpoints for
  tills. Reversal by managers/owners within 7 days with a reason (voids the voucher, audited).
- **Expiry:** earlier of validity and campaign end; checked on every use and marked by `ExpireCouponsJob` every 5
  minutes. Paused/ended campaigns keep claimed vouchers usable. Restricted plans hide offers and block claims but still
  redeem issued vouchers.
- **Also:** offer QR codes (live offer, else the menu); banners as public media while published; engagement events
  `offer_view`, `coupon_claim`, `coupon_redeem`; branches with offers and items given away cannot be deleted.
- **Schema:** 3 additive migrations — 11 tables and FK `qr_codes_campaign_fk`. No new dependencies.

## Evidence
- `phpunit`: **OK (541 tests, 7,034 assertions)** on MariaDB 10.11, random order (32 new tests, including
  real-MariaDB lock-wait concurrency tests with a second connection).
- One earlier full run hit an intermittent decode failure in the Phase 07 `QrExportTest` branch-sheet test (one
  cropped cell at 150 dpi); the test now rasterises the sheet at 300 dpi (test-only, separate commit), 25 reruns OK.
- Pint clean; `composer validate --strict` OK; Composer and npm audits clean; `npm run build` OK; lockfiles unchanged.
- Throwaway DB: fresh migrate, seeding twice, rollback of the 3 migrations and re-apply.
- Upgrade on a copy of the dev data at the Phase 07 schema: migrations applied, data kept.
- `route:cache`, `config:cache` OK; both new jobs in `schedule:list`.
- Screenshots: `docs/phases/08/screenshots/` (12, including a real claim → check → redeem). Full report:
  `docs/phases/08/test-report.md`.

## Upgrade note
Back up the database; deploy; `php artisan migrate --force`; `php artisan optimize`; keep the scheduler (every
minute) and queue cron entries. **Do not rotate `APP_KEY` once vouchers exist.**

## SRS deviations for review (ADR-0018)
1. `campaigns`: `audience`, `terms`, `voucher_validity_minutes`, `created_by`, lifecycle timestamps.
2. `coupons`: `access_token_hash`, `code_ciphertext`, `branch_id`, `redeemed_at`, `voided_at`.
3. `coupon_redemptions`: `public_id`, `campaign_id`, `idempotency_key`, `eligible_amount`, `qualifying_items`,
   `receipt_key`, `reversed_at`.
4. One POST route on the session-less customer portal (the claim), with token, nonce cookie and Origin protection
   instead of a session and CSRF.

## Risks
- Fraud at the till still depends on staff checking receipts (redemptions are attributed, audited and reversible).
- "One per person" needs verified customers (Phase 09).

## Not included
- Verified customers, per-customer limits and identity-based offers (Phase 09; prerequisites and pending integration
  tests in `docs/phases/08/handover.md`), loyalty (Phase 10), campaign analytics (Phase 11).
- No deployment, no messages to customers, no charges.

🤖 Generated with [Claude Code](https://claude.com/claude-code)

https://claude.ai/code/session_011mrd7brQZL2ovXrDYbacDT
