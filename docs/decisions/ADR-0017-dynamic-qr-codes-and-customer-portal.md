# ADR-0017: Dynamic QR codes and the mobile customer portal

- Status: Accepted. The owner approved all 22 Phase 07 decisions on 2026-12-07.
- Scope: SRS §04 (QR resolution flow, QR types), §07.5 (QR and engagement tables), §08 (permissions), §09.2 and
  §09.3 (workspace and customer routes), §10 (QRCodeService, QRCodeExportService, ScanTrackingService, events, jobs),
  §11 (customer layout), §12 (security and privacy).

## Context

Phase 06 delivered published menus, branch prices and availability, schedules and the public query
`MenuAvailabilityService::publicMenu()`, but customers could not reach them yet. Phase 07 adds the printed QR codes
that lead to the menus, the anonymous mobile portal, and privacy-conscious measurement of scans and visits.
Campaigns (Phase 08), customer identity (Phase 09), loyalty (Phase 10) and feedback (Phase 11) do not exist yet, so
QR codes for them cannot point anywhere.

## Decision

1. **Library.** QR matrices are produced by `chillerlan/php-qrcode` ^6.0 (MIT, pure PHP; adds
   `chillerlan/php-settings-container`). Its decoder is used by the tests to read our exports back.
2. **PDF.** A small PDF writer of our own (`App\Support\Pdf\PdfDocument`: rectangles, Helvetica text in WinAnsi,
   JPEG images, Flate) instead of a PDF library. Exports are decode-tested by rendering them as a phone would see
   them: PDFs with `pdftoppm` (poppler-utils), SVGs with `rsvg-convert` (librsvg2-bin). CI installs both; tests skip
   with a message where they are missing.
3. **Token.** Each code has a 20-character base62 token from a CSPRNG (rejection sampling, about 119 bits), unique
   across all restaurants (`qr_codes.public_token`, `ascii_bin`, so case matters). The token is the address
   (`/q/{token}`), is permanent and is never regenerated or reused.
4. **Types.** `restaurant`, `branch` and `table` codes now. `campaign`, `loyalty` and `feedback` are refused by the
   service and shown as "Coming later" until their modules exist (Phases 08, 10, 11). The destination is not stored
   as a URL: it is resolved at every scan from the code's branch and table and the menus available at that moment.
5. **Lifecycle.** No delete: codes are deactivated and reactivated. The plan limit `qr_codes.limit` counts active
   codes; creating or reactivating a code reserves a place under the restaurant row lock
   (`FeatureAccessService::reserve`), so concurrent requests cannot exceed it. Bulk table codes are all-or-nothing.
   A table or branch with QR codes cannot be deleted (it can be deactivated), so printed codes keep resolving.
6. **Destination rules.** Enforced by `QRCodeService` and the database: composite foreign keys
   `(tenant_id, branch_id)` → branches and `(tenant_id, branch_id, table_id)` → restaurant_tables (so a table always
   belongs to the code's branch and restaurant), plus the CHECK constraint `qr_codes_destination_chk`. Only active
   branches and tables can be chosen; reactivation requires them to be active. Restaurant-type codes require
   all-branch scope; staff limited to some branches manage only codes of those branches.
7. **Menu choice.** A scan resolves the branch, then lists the menus available there now; if exactly one is
   available it opens directly.
8. **Unavailable.** An unknown, malformed or inactive token, or a restaurant that is not active (pending, suspended,
   archived), gets the same 404 page, which names no restaurant, so tokens cannot be probed. A restaurant whose
   subscription is restricted (and the plan hides the public menu) gets a 503 "temporarily unavailable" page.
9. **Addresses.** Restaurants by slug (`/r/{slug}`); menus and items by `public_id` (ULID). The branch comes from
   `?branch={slug}` or the scanned code, otherwise the only active branch, otherwise none (base prices). The item page
   shows an item only when it is visible in a menu that is available now.
10. **No session.** Customer routes use a `portal` middleware group (queued cookies and route bindings only): no
    session, no CSRF token, no Livewire. They are GET-only. The language comes from `?lang=`, then the
    `mezaplus_lang` cookie, then the restaurant's default.
11. **Visitors.** One random first-party cookie (`mezaplus_visitor`: 40 characters, HttpOnly, Secure on HTTPS,
    SameSite=Lax, 90 days). The database stores only `HMAC-SHA256(cookie | tenant id, APP_KEY)`, so the same browser
    cannot be linked across restaurants. No IP address or user agent is stored: only a device class (mobile, tablet,
    desktop). Bots are not counted. With Do Not Track or Global Privacy Control, no cookie is set and the scan is
    counted anonymously. `CleanupExpiredVisitorSessionsJob` deletes expired sessions daily (03:10); their scans and
    events stay with `visitor_id` set to null.
12. **Scan vs visit.** A scan (`qr_scan_events`) is not a visit. A visit (`engagement_events.event_type = visit`)
    starts with a new visitor or after 30 idle minutes. Other events: `qr_scan` (written by the
    `RecordScanEngagement` listener of `QRCodeScanned`), `menu_view`, `item_view`. Search words are never sent to or
    stored by the server (search runs in the browser).
13. **Resilience.** Tracking is wrapped so that any failure is logged and the customer still gets the page.
    `QRCodeScanned` is dispatched after commit and its listener never throws. Rate limits per IP: 60/min for
    `/q/{token}` (`qr-scan`), 120/min for portal pages (`portal`), 30/min for staff downloads (`downloads`).
14. **Exports.** PNG (512, 1024 or 2048 px), SVG and printable PDF cards (A6, A5), and an A4 sheet with six table
    codes per page for a branch. Always dark modules on white with a quiet zone of 4 modules; error correction Q,
    or H when the restaurant logo is placed in the middle (logo space at most 22% of the symbol width). The colour
    must have at least 4.5:1 contrast with white. The card prints the restaurant name, an optional label (≤ 40
    characters) and an optional bilingual caption ("Scan for the menu / Changanua kuona menyu"). The printed URL is
    built from `APP_URL`.
15. **Public images.** `/r/{slug}/media/{media}/{thumb?}` serves only the logo, cover, photos of active items and
    images of active categories of an active restaurant. A 480 px WebP thumbnail is generated on first request and
    kept; responses carry `Cache-Control: public, max-age=604800` and `nosniff`.
16. **Plan restriction.** QR management sits behind `subscription.active` like the other workspace screens; printed
    codes keep resolving according to decision 8.
17. **Indexing.** `/r/...` pages may be indexed by search engines; `/q/...` responses carry
    `X-Robots-Tag: noindex, nofollow` and `Cache-Control: no-store`.
18. **Retention.** Visitor sessions 90 days after the last visit. Scan and engagement events are kept until the
    Phase 11 retention policy. A data-protection compliance check (Tanzania PDPA 2022) is required before launch.
19. **No Livewire on the portal.** Plain Blade with a small script (`resources/js/portal.js`) for search and
    category chips; pages work without JavaScript.
20. **Offers.** `/r/{slug}/offers` routes (SRS §09.3) arrive with campaigns in Phase 08.
21. **Table on scans (deviation).** `qr_scan_events` has an extra `table_id` column (not in SRS §07.5) so scans per
    table can be reported without joining codes whose destination might later change.
22. **No staff check-in.** Phase 07 has no staff-side "check-in" of visitors; verified visits come with customer
    identity (Phase 09) and loyalty (Phase 10).

## Deviations from the SRS (owner approved)
- `qr_scan_events.table_id` (decision 21).
- `visitor_sessions.device_type`: the device class of the first request, for reports without the user agent.
- `qr_codes` adds `public_id` (ULID for staff URLs, so the token never appears in staff routes or logs),
  `created_by` and `deactivated_at`.
- `restaurant_tables` gets a unique index `(tenant_id, branch_id, id)` as the target of the composite table key.
- The SRS customer layout mentions Alpine; the portal uses a small plain script instead (decision 19).
- `visitor_id` on `qr_scan_events` and `engagement_events` is a simple foreign key with `ON DELETE SET NULL`
  (a composite key with `tenant_id` cannot be nulled). The service only links visitors of the same restaurant.
- `customer_id` (all three tracking tables) and `qr_codes.campaign_id` are nullable columns without foreign keys
  until the `customers` (Phase 09) and `campaigns` (Phase 08) tables exist.

## Consequences
- Printed codes never need reprinting when menus, prices or hours change; deactivating a code is the only way to
  stop it, and it can be undone.
- Visitor counts are approximate by design (cookie clearing, DNT/GPC, bots).
- Before printing, `APP_URL` must be the final public `https://` domain: codes printed with another host keep
  pointing there.
- Server packages: GD (PNG) was already required; `pdftoppm` and `rsvg-convert` are needed only to run the decode
  tests, not in production.
