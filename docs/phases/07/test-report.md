# Phase 07 test report

## Environment
- Ubuntu 24.04 container, PHP 8.3.6 with GD (JPEG, PNG, WebP), Node 22.23 / npm 10.
- MariaDB 10.11.14 (local), with these databases:
  - `mezaplus_testing` for the test suite;
  - a throwaway database for the clean install, idempotent seeding and rollback (dropped afterwards);
  - the same throwaway database loaded with a copy of the dev data for the upgrade path (dropped afterwards);
  - `mezaplus` for local development: Phase 06 demo data upgraded in place, plus 14 demo QR codes for the screenshots.
- `pdftoppm` (poppler-utils 24.02) and `rsvg-convert` (librsvg2-bin) for the decode tests; Chromium and Playwright for
  the UI walkthrough.
- Date: 2026-12-07.

## Commands and results
| # | Command | Exit | Result |
|---|---|---|---|
| 1 | Baseline on `a70327d` before any Phase 07 change | 0 | OK (479 tests) |
| 2 | `PAO_DISABLE=1 php vendor/bin/phpunit --order-by=random` (MariaDB), seed 1796671150 | 0 | OK (509 tests, 6589 assertions) |
| 3 | same, seed 1796672069, **final code** (after the last view, layout and documentation changes) | 0 | **OK (509 tests, 6589 assertions)** |
| 4 | `php vendor/bin/phpunit tests/Feature/Qr` | 0 | OK (30 tests, 2380 assertions); the export decode tests ran (tools present), none skipped |
| 5 | `vendor/bin/pint --test` | 0 | passed |
| 6 | `composer validate --strict` | 0 | valid |
| 7 | `composer audit` | 0 | no advisories (including the two new packages) |
| 8 | `npm audit --omit=dev --audit-level=high` | 0 | 0 vulnerabilities |
| 9 | `npm run build` | 0 | OK (new entry `portal.js`, 1.1 kB) |
| 10 | `git diff a70327d -- composer.lock package.json package-lock.json` | 0 | only `chillerlan/php-qrcode` 6.0.1 and `chillerlan/php-settings-container` 3.3.0 added; npm files unchanged |
| 11 | Throwaway DB: `migrate --force`, then `db:seed --class=ProductionSeeder --force` twice | 0 | 35 migrations; seeding idempotent |
| 12 | Throwaway DB: `migrate:rollback --step=3 --force`, then `migrate --force` | 0 | the 3 Phase 07 migrations reverted and re-applied |
| 13 | **Upgrade path:** copy of the dev database rolled back to the Phase 06 schema (7 menu items, 39 tables kept), then `migrate --force` | 0 | 3 pending migrations applied; data kept; the new `restaurant_tables` index created over existing rows |
| 14 | `php artisan route:cache` and `config:cache` (then cleared) | 0 | both cache; 165 routes |
| 15 | Manual smoke test on `php artisan serve`: scan → 302 to the menu with `?branch=main` and the visitor cookie; unknown token 404; restaurant, menu, item pages 200; thumbnail WebP; rows written for the scan, visit, `qr_scan`, `menu_view`, `item_view` | — | as expected |
| 16 | Exports from the dev data decoded: PNG; SVG rendered by `rsvg-convert`; PDF card and the first sheet page rendered by `pdftoppm` | 0 | all decode to the code's URL |
| 17 | Playwright walkthrough (desktop 1366×860 at 2×; iPhone 13 in Swahili; desktop 1280 in English) | 0 | 12 screenshots; no console errors except the intended 404 of the unknown-token page; no horizontal overflow |

**Not run here:**
- MySQL 8.0 and PHP 8.4. The CI matrix runs them after push.
- A production-like host; scanning printed codes with real phones (the decode tests read the rendered files instead).

## New test classes (30 tests)
| Class | Tests | Covers |
|---|---|---|
| `QrCodeManagementTest` | 10 | **Owner creates table and restaurant codes through `QRCodeGenerator`**, permanent token format, update keeps token and destination, audit; 2,000 tokens unique and well-formed; **destination validation** (12 refusals incl. other restaurant's branch/table, table of another branch, reserved types, colour contrast, lengths, inactive table); **database refuses invalid and cross-tenant rows** (CHECK, composite FKs, global token uniqueness); case-sensitive tokens; **quota on active codes, deactivation frees a place, reactivation reserves, bulk all-or-nothing**, HTTP messages; **branch scope** (marketing manager limited to one branch: list, download, edit, status, sheet, Livewire), waiter 403, other restaurant 404; **tables and branches with codes cannot be deleted**; deactivate/reactivate over HTTP audited, inactive table blocks reactivation; escaped names/labels in HTML and SVG; invalid format/size 404. |
| `QrExportTest` | 2 | **PNG 512/1024/2048, SVG (rendered) and PDF A6/A5 (rendered) downloads decode to the scan URL, with a logo**; headers; text on the card; **A4 branch sheet: six active table codes in natural order, each cell cropped and decoded**, inactive code left out. |
| `PublicPortalTest` | 11 | **Table scan resolves branch and table**, records scan and visit, cookie flags, no session/XSRF cookie, same browser = same visitor, new visit after 30 idle minutes, nothing identifying stored; branch and restaurant codes, single menu vs list, branch-assigned menus; **identical 404 for unknown, malformed, inactive and suspended**, refused scans not counted; **503 when restricted**; **token survives menu rename, unpublish and republish; drafts hidden**; item pages (hidden, archived, unplaced, unknown → 404), **branch price**, `?lang=sw` and cookie; **menu schedule respected**; **tenant isolation** of menus, items and cache, accessibility markup; DNT, GPC, bots, **a throwing listener and a missing tracking table do not break browsing**; public media rules and 480 px thumbnail; scan rate limit (429 after 60). |
| `QrConcurrencyTest` | 2 | Real MariaDB, second connection: concurrent creation at the limit cannot exceed it; reactivation waits for the quota lock (lock wait timeout 1205). |
| `QrSupportTest` | 5 | Clean-up job deletes expired visitor sessions and keeps anonymous scans; schedule entry; device classes; design rules; matrix logo space ≤ 22% only with a logo; PDF writer structure (xref offsets, escaping, WinAnsi, metrics). |

Changed existing test: `SecurityBoundaryTest` now asserts the six customer routes are GET-only, throttled and outside
the `web` (session/CSRF) group, instead of asserting that no customer route exists.

Defects the new tests found and that were fixed before review are listed in implementation.md.

## Acceptance criteria → evidence
| Criterion | Tests |
|---|---|
| A scan resolves the correct branch/table | `PublicPortalTest::test_a_table_scan_resolves_branch_and_table_and_records_scan_and_visit`, `::test_branch_and_restaurant_codes_and_menu_choice` |
| The same token survives a menu update | `PublicPortalTest::test_the_token_survives_menu_changes_and_drafts_stay_hidden`, `QrCodeManagementTest::test_owner_creates_codes_with_permanent_random_tokens_through_the_generator` |
| A disabled or unknown token is handled safely | `PublicPortalTest::test_unknown_malformed_inactive_and_suspended_codes_look_the_same`, `::test_a_restricted_subscription_is_temporarily_unavailable` |
| Public drafts are hidden | `PublicPortalTest::test_the_token_survives_menu_changes_and_drafts_stay_hidden`, `::test_items_pages_show_only_visible_items_with_branch_prices_and_language` |
| Mobile accessibility | `PublicPortalTest::test_restaurant_page_and_tenant_isolation` (lang, viewport, skip link, landmark), mobile screenshots |
| Printed and exported codes decode | `QrExportTest` (PNG, rendered SVG, rendered PDF, sheet cells) |
| No cross-tenant cache leakage | `PublicPortalTest::test_restaurant_page_and_tenant_isolation`, `QrCodeManagementTest::test_the_database_refuses_invalid_and_cross_tenant_destinations`, `::test_branch_scope_permissions_and_isolation` |
| Deferred destination types are documented | ADR-0017 §4, handover.md (Phase 08 prerequisites), `QrCodeManagementTest::test_destinations_are_validated` (campaign refused) |
| Quota and concurrency | `QrCodeManagementTest::test_quota_counts_active_codes_and_bulk_creation_is_all_or_nothing`, `QrConcurrencyTest` |
| Tracking never breaks browsing; privacy | `PublicPortalTest::test_dnt_and_bots_and_failing_listeners_do_not_break_browsing`, `QrSupportTest::test_expired_visitor_sessions_are_deleted_and_scans_are_kept` |

## Screenshots (`screenshots/`)
- **Desktop (owner, English):** `qr-codes-index`, `qr-generator`, `qr-generator-preview`, `qr-edit`,
  `portal-menu-desktop-en`.
- **Mobile (customer, Swahili, iPhone 13):** `portal-menu-mobile-sw` (after scanning a table code),
  `portal-menu-search-mobile-sw`, `portal-restaurant-mobile-sw`, `portal-item-mobile-sw`,
  `portal-unavailable-mobile-sw`.
- **Printed:** `printed-table-card-a6`, `printed-branch-sheet-a4` (rendered from the exported PDFs).

The screenshots use fictitious local demo data and generated images. The printed codes point at the local
development address.
