# Phase 07: Dynamic QR codes and mobile customer portal

Implements MezaPlus Phase 07 per SRS v1.0 §04, §07.5, §08–§12 (QR and portal parts). Base: `main` @ `a70327d`.
Decisions are recorded in ADR-0017 (owner approved all 22).

## Summary
- **QR codes:** restaurant, branch and table codes with permanent 20-character random tokens at `/q/{token}`;
  destination checks in the service and the database (composite keys, CHECK); deactivate/reactivate instead of
  delete; codes for every table of a branch; `qr_codes.limit` on active codes under the restaurant lock; branch scope;
  audit. Campaign, loyalty and feedback types are reserved for their phases.
- **Staff UI:** QR codes list with 30-day scan counts; Livewire `QRCodeGenerator` with a live preview (colour with
  contrast check, logo, label, bilingual caption); downloads; A4 branch print sheet.
- **Exports:** PNG 512/1024/2048, SVG, PDF cards A6/A5 and an A4 sheet of 6, with quiet zone, ECC H under the logo;
  our own minimal PDF writer. Every format is decoded back in the tests.
- **Customer portal:** `/r/{slug}` restaurant page, menu list, menu, item and public images; published content only,
  branch prices and availability, search and category chips, featured items, EN/SW, branding, today's hours; no
  account, no session, no CSRF, no Livewire. Unknown or inactive codes get an identical 404; restricted subscriptions a
  503.
- **Measurement:** scans per code/branch/table/device class; visitor sessions from a random cookie stored only as a
  per-restaurant HMAC; visits after 30 idle minutes; menu and item views; no IP, user agent or search words; DNT/GPC
  respected; bots ignored; tracking failures never block customers; `QRCodeScanned` after commit; daily clean-up job.
- **Abuse controls:** rate limits (scans 60/min, pages 120/min, downloads 30/min); branches and tables with codes
  cannot be deleted.
- **Schema:** 3 additive migrations — `qr_codes`, `visitor_sessions`, `qr_scan_events`, `engagement_events`, one new
  index on `restaurant_tables`.
- **Dependency:** `chillerlan/php-qrcode` ^6.0 (MIT) with `chillerlan/php-settings-container`. CI installs
  `poppler-utils` and `librsvg2-bin` for the decode tests.

## Evidence
- `phpunit`: **OK (509 tests, 6,589 assertions)** on MariaDB 10.11, random order (30 new tests; export decode tests
  ran, none skipped).
- Pint clean; `composer validate --strict` OK; Composer and npm audits clean; `npm run build` OK; only the two new
  Composer packages in the lockfile.
- Throwaway DB: fresh migrate, `ProductionSeeder` twice, rollback of the 3 migrations and re-apply.
- Upgrade on a copy of the dev data rolled back to the Phase 06 schema: migrations applied, data kept.
- `route:cache`, `config:cache` OK.
- Screenshots: `docs/phases/07/screenshots/` (12, including rendered print exports). Full report:
  `docs/phases/07/test-report.md`.

## Upgrade note
Back up the database; **set `APP_URL` to the final https domain before printing any code**;
`composer install --no-dev`; `php artisan migrate --force`; `php artisan optimize`; keep the scheduler and queue cron
entries (daily visitor clean-up).

## SRS deviations for review (ADR-0017)
1. `qr_scan_events.table_id` and `visitor_sessions.device_type` added.
2. `qr_codes.public_id`, `created_by`, `deactivated_at`; unique index `restaurant_tables (tenant_id, branch_id, id)`.
3. Portal without Alpine (a small plain script) and without Livewire.
4. `visitor_id` foreign keys are simple (set null on delete); `customer_id` and `campaign_id` have no foreign keys until
   Phases 08–09.

## Not included
- Offers and campaign QR codes (Phase 08; prerequisites in `docs/phases/07/handover.md`), customer identity
  (Phase 09), loyalty (Phase 10), feedback codes and analytics dashboards (Phase 11).
- No deployment, no live messages or charges.

🤖 Generated with [Claude Code](https://claude.com/claude-code)

https://claude.ai/code/session_011mrd7brQZL2ovXrDYbacDT
