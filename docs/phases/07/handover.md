# Phase 07 handover

- **Base:** `main` @ `a70327d` (Phase 06 merged, PR #6)
- **Branch:** `phase/07-qr-portal` (head SHA reported at Gate A and in the PR)
- **Status:** ready for review, not pushed, not merged.

## Completed
- **QR codes:** restaurant, branch and table codes with permanent 20-character random tokens (`/q/{token}`);
  destination checks in the service and the database; deactivate/reactivate (no delete); codes for every table of a
  branch; `qr_codes.limit` on active codes under the restaurant lock; branch-scoped staff; audit `qr.*`.
- **Exports:** PNG 512/1024/2048, SVG, PDF cards A6/A5, A4 branch sheet (6 per page); logo, label, bilingual caption,
  quiet zone, contrast check; all decoded back in tests.
- **Customer portal:** restaurant page, menu list, menu, item, public images (480 px thumbnails); published content
  only; branch prices and availability; search and categories; EN/SW; branding; no account, no session; identical 404
  for unknown or inactive codes; 503 when the subscription is restricted.
- **Measurement:** scans (code, branch, table, device class), visitor sessions (HMAC cookie, 90 days), visits (30 idle
  minutes), menu and item views; no IP, user agent or search words; DNT/GPC respected; bots ignored; failures never
  block customers; daily clean-up job.
- **Safety:** rate limits (scan 60/min, pages 120/min, downloads 30/min); branches and tables with codes cannot be
  deleted.

Details: implementation.md and ADR-0017.

## Dependencies introduced
`chillerlan/php-qrcode` 6.0.1 (MIT) with `chillerlan/php-settings-container` 3.3.0. Test-only system tools:
`pdftoppm` (poppler-utils) and `rsvg-convert` (librsvg2-bin), installed by CI.

## Migration and rollback
**Upgrade** (docs/deployment.md, "Upgrading a Phase 06 installation to Phase 07"):
1. Back up the database.
2. Set `APP_URL` to the final public `https://` domain **before anyone prints a code**; `php artisan config:cache`.
3. Deploy (`composer install --no-dev`); `php artisan migrate --force` — 3 additive migrations (4 tables, 1 index).
4. `php artisan optimize`; confirm the scheduler and queue cron entries run (daily visitor clean-up).

**Rollback:**
- **Code:** redeploy the Phase 06 release; it ignores the new tables (printed codes then return 404).
- **Schema:** only without real data, `php artisan migrate:rollback --step=3`. With real data, restore the backup.

## Local verification
```bash
git checkout phase/07-qr-portal
composer install && npm ci && npm run build
sudo apt-get install poppler-utils librsvg2-bin       # for the export decode tests
php artisan migrate
DB_USERNAME=... DB_PASSWORD=... php vendor/bin/phpunit            # expect OK (509 tests)
php vendor/bin/phpunit tests/Feature/Qr                            # 30 tests
vendor/bin/pint --test
php artisan serve
```

To try it manually:
1. Publish a menu (Phase 06). Open **QR codes → New QR code**, choose **Table**, a branch and a table, a label; save.
2. **Download → PDF card (A6)**; scan it with a phone (with `php artisan serve --host=0.0.0.0` and `APP_URL` set to
   the computer's LAN address), or open `/q/{token}` from the list's address.
3. The phone opens the menu; switch to **SW**; search; open an item.
4. **Deactivate** the code and scan again: "Not available". **Activate** it again.
5. **Codes for every table → Create**, then **Print sheet**.

## Known issues and follow-ups
1. **APP_URL is printed into codes.** Codes printed while the site runs on a temporary host keep that host.
2. **Counts are approximate** by design (ADR-0017 §11–12).
3. **Data protection:** a PDPA 2022 compliance check (privacy notice wording, cookie, retention of events) is needed
   before launch; events have no retention limit until Phase 11.
4. **Portal cache headers:** pages are `private, no-cache`; a CDN in front must not cache `/r/*` HTML publicly.
5. **Inherited:** no page Content-Security-Policy yet; trusted proxies to configure for production (the rate limits use
   the client IP); owner MFA in Phase 12; merged remote branches `phase/01`–`phase/06` still to be deleted in the
   GitHub UI.

## Phase 08 (Promotional campaigns, coupons and redemption) prerequisites (not implemented)
SRS §05, §07.6, §08, §09.2–09.3, §10, §12. Roadmap gate: "Rules, claims, redemption; full lifecycle works."

- **Merge:** Phase 07 merged to `main`, CI green on MySQL 8.0 and MariaDB 10.11.
- **Tables (additive, SRS §07.6):** `campaigns`, `campaign_rewards`, `campaign_rules`, `campaign_branches`,
  `campaign_menu_items`, `campaign_categories`, `campaign_schedules`, `campaign_limits`, `coupons`,
  `coupon_redemptions`, `coupon_redemption_reversals`. Tenant-owned with composite `(tenant_id, …)` FKs to
  `branches`, `menu_items`, `menu_categories`, `media_assets` (banner) and `users` (`redeemed_by`, `reversed_by`).
- **QR link:** add the FK `qr_codes.campaign_id` → `campaigns` (composite `(tenant_id, campaign_id)`, restrict), enable
  `QrCodeType::Campaign` in `QrCodeType::enabled()`, extend `QRCodeService::destination()` and the scan controller
  (`/q/{token}` of a campaign code → the offer page if the campaign is live, else the menu). The CHECK constraint
  already allows `campaign` codes without a table. Existing restaurant/branch/table codes must keep working.
- **Customer routes (SRS §09.3):** `/r/{slug}/offers`, `/r/{slug}/offers/{campaign}`, and
  `POST /r/{slug}/offers/{campaign}/claim`. The `portal` group has **no session and no CSRF**: the claim POST needs an
  owner decision — e.g. a dedicated group with CSRF and a session, or a signed one-time form token — plus a rate
  limit. The SecurityBoundaryTest currently asserts customer routes are GET-only and must be updated deliberately.
- **Workspace routes (SRS §09.2):** `/campaigns` (index, create, edit, publish, pause), `/coupons` (index),
  `POST /coupons/validate`, `POST /coupons/redeem`; permissions `campaigns.view/create/update/publish/pause` and
  `coupons.view/validate/redeem/reverse` already exist in `PermissionCatalog` (Waiter: validate; Cashier: validate and
  redeem). Apply branch scope like `QrCodePolicy`.
- **Services (SRS §10):** `CampaignService` (draft, scheduled, active, paused, ended, archived),
  `CampaignEligibilityService::evaluate()` (validity, branch, schedule in the restaurant timezone, limits, approved
  rule operators only — never executable SQL/PHP), `CampaignSelectionService::availableOffers()`,
  `CouponIssuanceService::claim()`, `CouponRedemptionService::validate()/redeem()`.
- **Identity:** visitors are anonymous until Phase 09. Claims can be tied to `visitor_sessions.id` (the SRS
  `coupons.visitor_id`); `customer_id` stays nullable until Phase 09. **Restricted offers (verified identity),
  per-customer limits and birthday/returning-customer offers depend on Phase 09** — owner decision: hide them until
  Phase 09 or enforce per visitor in the meantime. Visitors with DNT/GPC have no visitor session.
- **Fraud controls (SRS §05, §12):** coupon codes random and unguessable, stored as `code_hash` plus `code_suffix`;
  expiry; throttling; transactions; row locks on `campaign_limits` (claimed/redeemed counters) and a unique
  constraint on `coupon_redemptions.coupon_id`; redemption reversal audited; real MySQL concurrency tests (pattern:
  `QrConcurrencyTest`, `MenuConcurrencyTest`).
- **Plan limits:** register any campaign counter with `FeatureAccessService::registerCounter()` and reserve under the
  tenant lock, like `qr_codes.limit`.
- **Engagement:** add event types (e.g. `offer_view`, `coupon_claim`, `coupon_redeem`) to `EngagementEventType`; keep
  tracking failure-safe through `ScanTrackingService::recordView()`-style helpers.
- **Policy reminders:** no rewards conditional on reviews or ratings (SRS §05); no live SMS/email/WhatsApp messages or
  charges without separate approval.
- **Owner decisions needed:** offer types in the first release; how claims work without identity (per visitor or
  only after Phase 09); claim form protection on the session-less portal; coupon code format and validity; who may
  reverse a redemption and within what time; campaign plan limits; whether campaign QR codes are printed now.
