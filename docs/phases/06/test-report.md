# Phase 06 test report

## Environment
- Ubuntu 24.04 container, PHP 8.3.6 with GD 2.3.3 (JPEG, PNG, WebP), Node 22.23 / npm 10.
- MariaDB 10.11.14 (local), with these databases:
  - `mezaplus_testing` for the test suite;
  - a throwaway database for the clean install, idempotent seeding and rollback (dropped afterwards);
  - a copy of the dev data for the upgrade path (dropped afterwards);
  - `mezaplus` for local development: Phase 05 demo data upgraded in place, plus a demo menu for the screenshots.
- Chromium and Playwright for the UI walkthrough.
- Date: 2026-12-07.

## Commands and results
| # | Command | Exit | Result |
|---|---|---|---|
| 1 | Existing suite during Phase 06 (ordered run), before the menu tests were added | 0 | OK (451 tests; the Phase 05 baseline count) |
| 2 | `PAO_DISABLE=1 php vendor/bin/phpunit --order-by=random` (MariaDB), seed 1796667378 | 0 | OK (479 tests, 4128 assertions) |
| 3 | same, seed 1796667844, **final code** (after the last view and mobile-layout changes) | 0 | **OK (479 tests, 4128 assertions)** |
| 4 | `vendor/bin/pint --test` | 0 | passed |
| 5 | `composer validate --strict` | 0 | valid |
| 6 | `composer audit` | 0 | no advisories |
| 7 | `npm audit --omit=dev` | 0 | 0 vulnerabilities |
| 8 | `npm run build` | 0 | OK |
| 9 | `git diff composer.lock package-lock.json` | 0 | no changes (no dependency added, upgraded or downgraded) |
| 10 | Throwaway DB: `migrate --force`, then `db:seed --class=ProductionSeeder --force` twice | 0 | 32 migrations; seeding idempotent (14 allergens, no duplicates) |
| 11 | Throwaway DB: `migrate:rollback --step=5 --force`, then `migrate --force` | 0 | the 5 Phase 06 migrations reverted and re-applied |
| 12 | **Upgrade path** on a copy of the Phase 05 dev database (3 restaurants, 3 draft menus): `migrate` | 0 | 5 pending migrations applied; restaurants and menus kept |
| 13 | `php artisan route:cache` and `config:cache` (then cleared) | 0 | both cache; 152 routes |
| 14 | Playwright walkthrough (desktop 1366×860; iPhone 13 in Swahili), including native drag-and-drop reorder | 0 | 11 screenshots; reorder persisted; no browser console errors |

**Not run here:**
- MySQL 8.0 and PHP 8.4. The CI matrix runs them after push.
- A production-like host.

## New test classes (28 tests)
| Class | Tests | Covers |
|---|---|---|
| `MenuLifecycleTest` | 6 | **Owner publishes a complete bilingual menu through the UI**; publish refused until the menu and restaurant are complete (errors vs translation warnings, restricted subscription); **drafts and archived menus never returned by the public query**; suspended restaurant shows no menus; unpublish/archive/restore/delete rules (never the last menu, items kept); unique, validated names and slugs. |
| `MenuCatalogueTest` | 8 | Categories two levels deep, same menu, no cycles; ordering, delete and slug rules; the same item in several menus and categories; **cross-tenant links refused by the service and by the database**; item rules, sizes and placements; **item quota on create, duplicate and restore**; photos resized, limited to 4, cleaned up; modifier groups and dietary tags. |
| `MenuPricingAvailabilityTest` | 4 | **Branch prices and availability override base values** (items and sizes, "from" prices, sold out); menus offered at assigned branches only; **schedules in the restaurant timezone including overnight windows**; public cache expires at schedule boundaries and on changes. |
| `MenuAccessTest` | 4 | Every menu screen renders; **permissions and branch scope** (read-only staff, branch-scoped availability only for own branches, other restaurants 404); Livewire `CategorySorter`/`MenuBuilder` and `MenuItemForm` re-check permissions. |
| `MenuConcurrencyTest` | 2 | Real MariaDB, second connection: concurrent item creation cannot exceed the limit; restoring an item waits for the quota lock (lock wait timeout). |
| `WeeklyScheduleTest` (unit) | 4 | Empty schedule, overnight and Sunday→Monday windows, whole-day windows, invalid input. |

Changed existing test: `RestaurantSetupTest` now creates a menu item through `MenuItemForm` before expecting every
readiness item to be done, because Phase 06 adds the blocking "Menu has items" item.

## Acceptance criteria → evidence
| Criterion | Tests |
|---|---|
| Owner builds and publishes a bilingual menu | `MenuLifecycleTest::test_owner_publishes_a_complete_bilingual_menu_through_the_ui` |
| Publish validates the menu | `MenuLifecycleTest::test_publish_is_refused_until_the_menu_and_restaurant_are_complete` |
| Drafts never public; preview authorized only | `MenuLifecycleTest::test_drafts_and_archived_menus_are_hidden_from_the_public_query`, `MenuAccessTest::test_permissions_and_branch_scope` |
| Branch overrides take precedence | `MenuPricingAvailabilityTest::test_branch_prices_and_availability_override_the_base_values` |
| Schedules and branches | `MenuPricingAvailabilityTest::test_menus_are_offered_at_assigned_branches_only`, `::test_schedules_run_in_the_restaurant_timezone_including_overnight_windows` |
| Tenant isolation | `MenuCatalogueTest::test_cross_tenant_links_are_refused_by_the_service_and_the_database` |
| Plan limit, also under concurrency | `MenuCatalogueTest::test_item_quota_is_enforced_on_create_duplicate_and_restore`, `MenuConcurrencyTest` |
| Cache invalidation after commit | `MenuPricingAvailabilityTest::test_the_public_cache_expires_at_schedule_boundaries_and_on_changes` |

## Screenshots (`screenshots/`)
- **Desktop (owner, English):** `menus-index`, `menu-builder`, `menu-category-form`, `menu-preview-en`,
  `menu-item-library`, `menu-item-form`, `menu-availability`, `modifier-groups`.
- **Mobile (Swahili):** `menu-preview-mobile-sw`, `menu-builder-mobile-sw`, `menu-availability-mobile-sw`.

The screenshots use fictitious local demo data and generated images.
