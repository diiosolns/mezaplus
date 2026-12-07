# Phase 07 plan: Dynamic QR codes and mobile customer portal

- **SRS:** §04 (QR resolution flow, QR types), §07.5 (QR and engagement tables), §08 (permissions), §09.2 and §09.3
  (workspace and customer routes), §10 (QRCodeService, QRCodeExportService, ScanTrackingService, events, jobs), §11
  (customer layout), §12 (security and privacy).
- **Base:** `main` @ `a70327d` (Phase 06 merged, PR #6).
- **Branch:** `phase/07-qr-portal`.
- **Decisions:** the owner approved all 22 recommendations on 2026-12-07. They are recorded in
  [ADR-0017](../../decisions/ADR-0017-dynamic-qr-codes-and-customer-portal.md).

## Scope
1. **Dependency:** `chillerlan/php-qrcode` ^6.0 (MIT), the only new package.
2. **Schema (additive, 3 migrations):** `qr_codes`, `visitor_sessions`, `qr_scan_events`, `engagement_events`, and a
   unique index on `restaurant_tables (tenant_id, branch_id, id)`. `customer_id` and `campaign_id` are nullable
   columns; their foreign keys come in Phases 08–09.
3. **Services:** `QRCodeService` (tokens, destinations, lifecycle, quota), `QRCodeExportService` (PNG, SVG, PDF,
   branch sheet), `ScanTrackingService` (visitors, scans, visits, views), `PublicPortal`; a minimal PDF writer.
4. **Events and jobs:** `QRCodeScanned` after commit with `RecordScanEngagement`; daily
   `CleanupExpiredVisitorSessionsJob`.
5. **Staff UI:** QR codes list, Livewire `QRCodeGenerator` with live preview, downloads, codes for every table,
   branch print sheet, deactivate/reactivate; `QrCodePolicy` with branch scope; `qr_codes.limit`.
6. **Customer portal:** `/q/{token}` and `/r/{slug}` pages (restaurant, menus, menu, item, images) on a session-less
   `portal` middleware group; EN/SW; branding; search and categories; rate limits.
7. **Guards:** branches and tables with QR codes cannot be deleted.
8. **Tests:** management, exports decoded back (PNG, SVG, PDF), portal, MySQL concurrency, support units; CI
   installs the decode tools.
9. **Docs:** ADR-0017, reference docs, owner guide, phase records, screenshots; Phase 08 prerequisites.

## Out of scope
Campaign, loyalty and feedback QR destinations and `/r/{slug}/offers` (Phases 08, 10, 11). Customer accounts and
verification (Phase 09). Analytics dashboards and exports (Phase 11). Ordering (SRS exclusion).

## Risks
- QR codes print `APP_URL`; codes printed before the final domain is configured keep the wrong host.
- Visitor counts are approximate by design (cookies cleared, DNT/GPC, bots).
- Tracking data needs a data-protection review (Tanzania PDPA 2022) before launch.
