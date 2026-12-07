# Phase 06 plan: Digital menu management

- **SRS:** §04 (digital menu), §07.4 (menu tables), §08 (permissions), §09.2 (workspace routes), §10 (services,
  events, caching), §10.3 (Livewire components), §11 (UI).
- **Base:** `main` @ `28d12e2b8c235955ea5e55046f79220e0ccc09f7` (Phase 05 merged, PR #5).
- **Branch:** `phase/06-digital-menu`.
- **Decisions:** the owner approved all 14 recommendations on 2026-12-07. They are recorded in
  [ADR-0016](../../decisions/ADR-0016-digital-menu-management.md).

## Scope
1. **Schema (additive, 5 migrations):** 19 new tables (menu translations, branches and schedules; categories and
   their translations; items, placements, translations, photos, sizes, branch prices, size branch prices; modifier
   groups, options and links; dietary tags and links; allergens and links) and `menus.archived_at`.
2. **Services:** `MenuService` (lifecycle, publish validation), `MenuAvailabilityService`, `MenuPricingService`,
   plus `MenuCategoryService`, `MenuItemService`, `ModifierGroupService`, `DietaryTagService`,
   `MenuBranchOverrideService`, `MenuViewBuilder`, `MenuCache`.
3. **Events and caching:** `MenuPublished`, `MenuUpdated`, `MenuItemUpdated` after commit; cache per restaurant,
   branch and locale, expiring at schedule boundaries.
4. **Livewire:** `MenuBuilder`, `MenuItemForm`, `CategorySorter`, `AvailabilityManager`.
5. **Rules:** draft → published → archived; publish validation; preview for members only; plan limit
   `menu_items.limit`; branch scope; cross-tenant links refused by service and database.
6. **UI (EN/SW):** Menus, menu builder, preview, Menu items, item form, Add-ons, Availability; navigation by
   permission; mobile layouts.
7. **Tests:** lifecycle, catalogue, pricing and availability, access, MySQL concurrency, weekly schedules.
8. **Docs:** ADR-0016, reference docs, owner guide, phase records, screenshots.

## Out of scope
Ordering, cart and checkout (SRS scope exclusion). Public menu pages, public image route, QR codes and visitor
sessions (Phase 07). Menu versioning. Nutrition data.

## Risks
- Live edits to a published menu are visible at once (no versioning, ADR-0016 §8).
- Menu photos add to the private storage that must be backed up.
