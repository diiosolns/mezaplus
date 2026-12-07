# Phase 06 implementation

Decisions: [ADR-0016](../../decisions/ADR-0016-digital-menu-management.md). Base `28d12e2`.

## Schema (5 additive migrations, `2026_12_10_100100`–`100500`)
| Migration | Tables |
|---|---|
| 100100 | `menus.archived_at` (nullable); `menu_translations`, `menu_branches`, `menu_schedules` |
| 100200 | `menu_categories` (two levels; composite FK `(tenant_id, menu_id, parent_id)` keeps the parent in the same menu), `category_translations` |
| 100300 | `menu_items` (restaurant item library), `menu_item_categories` (placements), `menu_item_translations`, `menu_item_images`, `menu_item_variants`, `menu_item_branches`, `variant_branch_prices` |
| 100400 | `modifier_groups`, `modifier_options`, `menu_item_modifier_groups` |
| 100500 | `dietary_tags` (per restaurant), `menu_item_dietary_tags`, `allergens` (global), `menu_item_allergens` |

Every tenant table has `tenant_id` and composite foreign keys `(tenant_id, …)` to its parents, so a row can never
point at another restaurant's data. Existing data is not changed; existing menus stay drafts. Details:
[docs/database/schema.md](../../database/schema.md).

## Code
- **Enums** `app/Enums/Menu`: `MenuItemStatus`, `CategoryStatus`, `OptionStatus`; `MenuStatus` gains labels and
  badges; `MediaPurpose` gains `MenuItem` and `Category`.
- **Models** `app/Models/Menu/*` (all `BelongsToTenant` except `Allergen`), `HasTranslatedName`;
  `Support\Time\WeeklySchedule`.
- **Services** `app/Services/Menu`:
  - `MenuService` — create, update, translations, branches, schedule, reorder, `publishCheck()` →
    `MenuPublishCheck` (errors and warnings), publish, unpublish, archive, restore, delete (row locks).
  - `MenuCategoryService` — two-level tree, slugs per menu, ordering, image, status, delete.
  - `MenuItemService` — create, update, translations, sizes, photos (≤ 4, one main), placements, modifiers, tags,
    allergens, status, duplicate, delete; create/duplicate/restore reserve `menu_items.limit`.
  - `ModifierGroupService`, `DietaryTagService` (defaults at registration or first use), `MenuBranchOverrideService`.
  - `MenuPricingService::resolve()` → `ResolvedPrice`; `forDisplay()` for "from" prices.
  - `MenuAvailabilityService` — `resolve()`, `publicMenu()`, `isAvailable()`, `nextChange()`; published only,
    active restaurant, subscription not restricted, branch assignment, schedule.
  - `MenuViewBuilder` (display array), `MenuCache` (tenant-prefixed, versioned), `MenuInput` (price and text parsing).
- **Events/listener:** `MenuPublished`, `MenuUpdated`, `MenuItemUpdated` (`ShouldDispatchAfterCommit`) →
  `InvalidateMenuCache`.
- **Exceptions:** `MenuRuleViolation` (with field), `MenuNotPublishable` (with the check).
- **Wiring:** `FeatureAccessService` counter `menu_items.limit`; readiness item "Menu has items" (blocking);
  `MenuPolicy`, `MenuItemPolicy`; registration creates default dietary tags.
- **HTTP:** controllers in `app/Http/Controllers/Tenant/Menu` (`MenuController`, `MenuCategoryImageController`,
  `MenuItemController`, `ModifierGroupController`, `DietaryTagController`, `MenuAvailabilityController`); image
  uploads use `throttle:uploads`. Routes in [docs/routes.md](../../routes.md).
- **Livewire** `app/Livewire/Tenant/Menu`: `MenuBuilder`, `CategorySorter`, `MenuItemForm`, `AvailabilityManager`
  (shared `Concerns\UsesMenu`; locked public ids; policy checks on every action).
- **Views:** `tenant/menus/*`, `tenant/menu-items/*`, `tenant/modifier-groups/*`, `livewire/tenant/menu/*`;
  drag-and-drop with Alpine (no new dependency).
- **Navigation:** Menus, Menu items, Availability (`menus.view`).
- **Translations:** every new string in `lang/sw.json` (including the 14 allergens and 5 default tags).
- **Config/seed:** `config/menu.php`, media purposes in `config/media.php`, `MenuReferenceSeeder` in `ProductionSeeder`.

## Security notes
- Tenant isolation at three levels: global scope (fails closed), service checks, composite foreign keys.
- Shared menu changes need `menus.*` and all-branch scope; branch-scoped staff change only their branches' prices and
  availability. Livewire actions re-check policies; public ids are locked properties.
- Drafts and archived menus never leave `MenuAvailabilityService`; the preview is a member-only route.
- Prices validated server-side (non-negative, ≤ 100,000,000.00, two decimals), compared in cents.
- Photos go through `MediaService` (Phase 05 checks, WebP re-encode, private storage); image ownership is checked
  against the item.
- All text escaped in Blade; every change audited (`menu.*`).

## Dependencies
None added, upgraded or removed. `composer.lock` and `package-lock.json` unchanged.
