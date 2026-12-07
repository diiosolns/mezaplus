# Phase 07 implementation

Decisions: [ADR-0017](../../decisions/ADR-0017-dynamic-qr-codes-and-customer-portal.md). Base `a70327d`.

## Dependency
`chillerlan/php-qrcode` 6.0.1 (MIT) and its dependency `chillerlan/php-settings-container` 3.3.0. No other Composer
or npm package was added, upgraded or downgraded; `composer.lock` changes only by these two entries.

## Schema (3 additive migrations, `2026_12_11_100100`–`100300`)
| Migration | Changes |
|---|---|
| 100100 | `qr_codes` (global unique `public_token`, composite FKs to `branches` and `restaurant_tables`, CHECK `qr_codes_destination_chk`); unique index `restaurant_tables_branch_id_uq (tenant_id, branch_id, id)` |
| 100200 | `visitor_sessions` (HMAC `public_id`, `device_type`, `expires_at`) |
| 100300 | `qr_scan_events` (with `table_id`), `engagement_events` |

Details: [docs/database/schema.md](../../database/schema.md).

## Code
- **Enums** `app/Enums/Qr`: `QrCodeType` (enabled types, labels), `QrCodeStatus`, `DeviceType::fromUserAgent()`,
  `EngagementEventType`.
- **Models** `app/Models/Qr`: `QrCode` (token hidden; `url()` builds `/q/{token}` from `APP_URL`), `QrScanEvent`,
  `VisitorSession`, `EngagementEvent`.
- **Services** `app/Services/Qr`:
  - `QRCodeService` — `generate()`, `generateForTables()` (all or nothing), `update()` (name and design only),
    `deactivate()`, `activate()` (reserve, then lock), `resolve()`; tokens by rejection sampling from `random_int`,
    retry on a unique collision; audit `qr.created`, `qr.updated`, `qr.deactivated`, `qr.activated`,
    `qr.table_codes_created`.
  - `QrDesign` (validated design settings), `QrMatrixEncoder` (ECC Q, or H with a centred logo space ≤ 22%),
    `QRCodeExportService` (PNG with GD, SVG, PDF card A6/A5, A4 sheet of 6; logo flattened on white; label and
    bilingual caption), `App\Support\Pdf\PdfDocument` + `HelveticaMetrics`.
  - `PublicPortal` (active restaurant by slug, branch from `?branch` or the only branch, language from `?lang`, cookie,
    default; plan visibility) and `ScanTrackingService` (visitor HMAC cookie, scans, visits, menu/item views; every
    call catches and logs its own failures).
- **Events/jobs:** `QRCodeScanned` (`ShouldDispatchAfterCommit`) → `RecordScanEngagement`;
  `CleanupExpiredVisitorSessionsJob` scheduled daily at 03:10 as `qr:cleanup-visitor-sessions`.
- **Controllers:** `Customer\QrScanController`, `Customer\PortalController` (services resolved per request),
  `Customer\PublicMediaController` (purpose checks, lazy 480 px WebP thumbnail), `Tenant\Qr\QrCodeController`.
- **Livewire:** `Tenant\Qr\QRCodeGenerator` (create and edit, inline SVG preview with a fixed preview token).
- **Policy:** `QrCodePolicy` (permission plus branch scope; restaurant codes need all branches).
- **Routes:** `routes/tenant.php` (QR screens in the `subscription.active` group), `routes/customer.php` (portal);
  `bootstrap/app.php` registers the `portal` middleware group; rate limiters `qr-scan`, `portal`, `downloads`.
- **Views:** `tenant/qr-codes/{index,form}`, `livewire/tenant/qr/qr-code-generator`, `layouts/portal`,
  `customer/{restaurant,menus,menu,item,_item,unavailable}`; `resources/js/portal.js` (search, category chips).
- **Config:** `config/qr.php`; navigation entry **QR codes** (`qr_codes.view`); 94 Swahili strings.

## Changes to existing code
- `FeatureAccessService` registers the `qr_codes.limit` counter (active codes).
- `BranchService::delete()` and `TableService::delete()` refuse records that have QR codes.
- `MediaService::delete()` also removes the public thumbnail.
- `layouts/tenant.blade.php`: the workspace navigation wraps instead of overflowing (the new item pushed it 95 px past
  a 1366 px screen).
- `SecurityBoundaryTest`: now asserts the exact GET-only, throttled, session-less customer route set.
- CI: installs `poppler-utils` and `librsvg2-bin` for the decode tests.

## Defects found during this phase and fixed before review
- `QRCodeService::activate()` compared Eloquent `value('status')` (an enum, because of the cast) with strings, so
  reactivation refused active branches and tables. Found by `QrCodeManagementTest`.
- The logo space was rounded up to an odd width (24% of a 37-module symbol, above the approved 22%); now rounded down.
- `PortalController` held request-scoped services from its constructor; with a reused controller instance (tests, or
  a long-running worker) the branch lookup ran against a stale tenant context. Services are now resolved per request.
- Portal: the active language button was white on white; the staff generator preview SVG overflowed its card.
