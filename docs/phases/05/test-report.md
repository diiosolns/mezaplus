# Phase 05 test report

## Environment
- Ubuntu 24.04 container, PHP 8.3.6 with GD 2.3.3 (JPEG, PNG, WebP), Node 22.23 / npm 10.
- MariaDB 10.11.14 (local), with these databases:
  - `mezaplus_testing` for the test suite;
  - two throwaway databases, one for the clean install and rollback, one for the upgrade on a copy of the dev data
    (both dropped afterwards);
  - `mezaplus` for local development: the Phase 04 demo data, upgraded in place, plus Phase 05 demo data for the
    screenshots.
- Chromium and Playwright for the UI walkthrough.
- Date: 2026-12-07.

## Commands and results
| # | Command | Exit | Result |
|---|---|---|---|
| 1 | Baseline on `acf2219` before any change: `PAO_DISABLE=1 php vendor/bin/phpunit` | 0 | OK (395 tests, 3043 assertions) |
| 2 | `PAO_DISABLE=1 php vendor/bin/phpunit --order-by=random` (DB_HOST=127.0.0.1, MariaDB), seed 1796650925 | 0 | OK (451 tests, 3580 assertions) |
| 3 | same, seed 1796651349, final code (after the hours hint wording and the `/storage` route assertion) | 0 | **OK (451 tests, 3582 assertions)** |
| 4 | `vendor/bin/pint --test` | 0 | passed |
| 5 | `composer validate --strict` | 0 | valid |
| 6 | `composer audit` | 0 | no advisories |
| 7 | `npm audit --omit=dev` | 0 | 0 vulnerabilities |
| 8 | `npm run build` | 0 | CSS 1,024.85 kB / 147.25 kB gzip; JS 206.38 kB / 61.48 kB gzip (unchanged) |
| 9 | `git diff composer.lock package-lock.json` | 0 | no changes (no dependency added, upgraded or downgraded) |
| 10 | Throwaway DB: `migrate --seed --force` | 0 | 27 migrations, `ProductionSeeder` OK |
| 11 | Throwaway DB: `migrate:rollback --step=4 --force`, then `migrate --force` | 0 | the 4 Phase 05 migrations reverted and re-applied; 27 ran, 0 pending |
| 12 | **Upgrade path** on a copy of the Phase 04 dev database (3 restaurants, 5 branches, 3 menus): `migrate`, `migrate:rollback --step=4`, `migrate` | 0 | applied, reverted and re-applied; counts unchanged; no profiles created until first use (lazy creation covered by `BrandingAndProfileTest`) |
| 13 | `php artisan route:cache` and `config:cache` (then cleared) | 0 | both cache; 121 routes (51 `tenant.*`) |
| 14 | Unsigned request to Laravel's `/storage/{path}` for a stored image (dev server) | — | 403 (also asserted in `MediaUploadTest`) |
| 15 | Playwright walkthrough (desktop 1366×860; iPhone 13 in Swahili) | 0 | 12 screenshots, no browser console errors |

**Not run here:**
- MySQL 8.0 and PHP 8.4. The CI matrix runs them after push.
- A production-like host: GD WebP support and PHP upload limits must be checked there (docs/deployment.md).

## New test classes (`tests/Feature/Restaurant`, 56 tests)
| Class | Tests | Covers |
|---|---|---|
| `MediaUploadTest` | 18 | JPEG/PNG/WebP re-encoded to WebP in `tenants/{id}/media/`; large images scaled to the purpose box; **EXIF/GPS stripped and orientation applied**; **polyglot payload removed**; unsafe uploads refused with nothing stored (SVG with script, GIF, PHP and HTML named as images, a fake JPEG header, empty file, too small, wider than the side limit); size and pixel limits; service refuses without a tenant; **media served only to members of its restaurant** (headers, ETag, 404 for another restaurant, `/storage` route refused); a profile cannot reference another restaurant's media (DB); replaced/removed images deleted; permission and rate limit. |
| `BranchHoursTest` | 15 | Regular and split hours; **overnight periods including Sunday into Monday**; 24-hour days; **restaurant timezone decides**; invalid weeks refused and nothing changed (overlaps, overnight spill overlaps including Sunday into Monday, more than 3 periods, bad times, unknown day — data provider); exceptions replace the day and its overnight spill; HTTP form; branch scope; another restaurant's hours not reachable. |
| `TableManagementTest` | 7 | Owner manages tables; **duplicates blocked within a branch only, case-insensitive**; ranges; invalid input; **branch-scoped employees limited to their branches**; a table only reachable through its own branch and restaurant; branch with tables cannot be deleted. |
| `BrandingAndProfileTest` | 10 | Registration creates profile and default branding; lazy profile for older restaurants; profile, contacts, timezone and validation; **social links https on the network only** (look-alike hosts refused); `BrandingEditor` live preview and allowlists (CSS injection refused); **advanced branding by plan, downgrade keeps values, public DTO uses defaults**; DTO cached, refreshed after changes, contrast text colour; escaping; managers only, Livewire re-checks permission after demotion; another restaurant's context cannot write. |
| `RestaurantSetupTest` | 4 | **Owner completes the full configuration over HTTP** (profile, social, location, hours, tables, logo, cover → 100% ready); **registration's branch and draft menu reused, not duplicated**; blocking vs recommended items, inactive branch hours do not count, `extend()`; settings for managers only, navigation; **plan quota still blocks a second branch on Starter**; tables not limited. |
| `RestaurantConcurrencyTest` | 2 | Real MariaDB, second connection: an uncommitted insert of the same number makes the other request wait on the unique index; the loser of a race gets `DuplicateTableNumber`, nothing audited. |

No existing test was changed.

## Acceptance criteria → evidence
| Criterion | Tests |
|---|---|
| Owner can complete restaurant configuration | `RestaurantSetupTest::test_owner_completes_the_restaurant_configuration` |
| Branch-specific employee restrictions work | `TableManagementTest::test_branch_scope_limits_employees_to_their_branches`, `BranchHoursTest::test_branch_scope_applies_to_hours` |
| Duplicate table numbers blocked within a branch | `TableManagementTest::test_duplicate_table_numbers_are_blocked_within_a_branch_only`, `RestaurantConcurrencyTest` |
| Invalid cross-tenant media blocked | `MediaUploadTest::test_media_is_served_only_to_members_of_its_restaurant`, `::test_a_profile_can_never_reference_another_restaurants_media` |
| Unsafe uploads rejected | `MediaUploadTest::test_unsafe_uploads_are_rejected_and_nothing_is_stored`, `::test_a_polyglot_image_loses_its_payload`, `::test_size_and_pixel_limits_are_enforced` |
| Timezone and overnight hours correct | `BranchHoursTest::test_overnight_periods_…`, `::test_the_restaurant_timezone_decides`, `::test_exceptions_replace_the_day_and_its_overnight_spill` |
| Plan quotas enforced | `RestaurantSetupTest::test_plan_quota_still_limits_branches`, `BrandingAndProfileTest::test_advanced_branding_needs_the_plan_feature_…` |

## Screenshots (`screenshots/`)
- **Desktop (owner, English):** `tenant-setup-readiness`, `tenant-settings-profile`, `tenant-branding-editor`,
  `tenant-branding-live-preview` (unsaved colour in the preview), `tenant-branches-index`, `tenant-branch-hours`
  (split and overnight periods, special dates), `tenant-branch-location`, `tenant-tables`,
  `tenant-tables-duplicate-error`.
- **Mobile (Swahili):** `tenant-setup-mobile-sw`, `tenant-branch-hours-mobile-sw`, `tenant-tables-mobile-sw`.

The screenshots use fictitious local demo data (`demo.test` addresses, `.example` websites, generated images).
