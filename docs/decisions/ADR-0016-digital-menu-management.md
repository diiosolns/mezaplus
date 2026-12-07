# ADR-0016: Digital menu management

- Status: Accepted. The owner approved all 14 Phase 06 decisions on 2026-12-07.
- Scope: SRS §04 (menu management), §07.4 (menu tables), §08 (permissions), §09.2 (workspace routes), §10
  (MenuService, MenuAvailabilityService, MenuPricingService), §10.3 (Livewire components), §11 (UI).

## Context

Every restaurant already has one draft `menus` row from registration (Phase 02). Phase 05 added the restaurant
profile, branches with opening hours, tables, safe image uploads (`MediaService`) and the publish readiness checklist.
Phase 06 adds what customers will read: menus, categories, items with photos, sizes (variants), modifiers, dietary
tags and allergens, translations, branch prices and availability, schedules, and a draft → published → archived
lifecycle. Customers see menus from Phase 07 (QR codes and the public portal); ordering is not in scope.

## Decision

1. **Ownership.** Items belong to the restaurant (an *item library*), not to a menu. A category belongs to one menu;
   items join categories through `menu_item_categories`, so one item can appear in several categories and menus and
   is edited once. Categories are at most two levels deep (category → subcategory). A parent must be in the same
   menu — enforced by the service and by a composite foreign key `(tenant_id, menu_id, parent_id)` — and cycles are
   refused.
2. **Languages.** The base fields (`name`, `description`) are in the restaurant's default language
   (`tenants.locale`). The other supported language (EN/SW) is optional and stored in translation rows; a missing
   translation falls back to the base text. Publishing warns about missing translations but does not block.
3. **Small-name translations (deviation).** Sizes (variants), modifier groups, modifier options and custom dietary
   tags keep their translations in a JSON `translations` column (`{"sw": "…"}`) instead of separate translation
   tables. These are short names with no description; one column keeps the schema smaller.
4. **Prices.** TZS (the restaurant currency) as `DECIMAL(18,2)`, never negative, at most 100,000,000.00; input
   accepts `15,000` or `4500.50`. A size price replaces the item price. A branch price replaces the item price at that
   branch; a branch size price replaces the size price at that branch. Modifier options add a fixed amount and have
   no branch override. Prices are compared in cents (`Money::toCents`), never as floats.
5. **Availability chain.** An item is shown when: it is active and not switched off at the branch; it is placed in an
   active category whose parent (if any) is active; and the menu is published, offered at the branch and inside its
   schedule. A size is shown when it is active and not switched off at the branch. An item with sizes is shown only
   while at least one size is available there.
6. **Branches.** A menu with no branches assigned is offered at every branch.
7. **Schedules.** Up to 3 windows per day in the restaurant timezone (`tenants.timezone`). An end time at or before
   the start runs past midnight (equal times = 24 hours). No windows means always available. Schedules are
   independent of branch opening hours. Several menus can be live at once; they are listed by their sort order.
   Cached availability expires at the next window boundary, or after one day at most.
8. **Lifecycle.** Draft → published → archived. Edits to a published menu apply live (no versioning). Publishing
   requires: every blocking readiness item (including the new "Menu has items"), at least one visible category with
   at least one active item, and a subscription that is not restricted. Unpublish and restore return to draft. Only
   draft or archived menus can be deleted, and never the restaurant's last menu; deleting a menu deletes its
   categories but keeps the items.
9. **Branch scope.** The menu is shared by every branch, so creating or changing menus, categories, items, modifier
   groups and tags needs `menus.*` **and** all-branch scope. Members limited to some branches may only change branch
   prices and availability, and only for their branches (`menus.update` checked with the branch).
10. **Plan limit.** Every item that is not archived counts against `menu_items.limit`; archiving frees a place.
    Create, duplicate and restore call `FeatureAccessService::reserve()` inside the transaction (tenant row lock), so
    concurrent requests cannot exceed the limit. Sizes and options do not count. No new plan feature.
11. **Images.** Up to 4 photos per item, one of them the main photo; one image per category. Both go through
    `MediaService` (new purposes `menu_item`, `category`: at least 400×300, resized to fit 1200×1200, WebP). Staff see
    them through the member-only media route; Phase 07 adds the public route.
12. **Item fields.** Name and base price required; description up to 1,000 characters; preparation time 1–240
    minutes (optional); featured flag; status active, hidden or archived. Slugs are generated: unique per restaurant
    for items, per menu for categories, per restaurant for menus.
13. **Allergens and dietary tags.** Allergens are one global list of the 14 major allergens (seeded, names in EN and
    SW). Dietary tags are per restaurant: defaults (vegetarian, vegan, halal, gluten-free, spicy) are created at
    registration (or on first use for older restaurants) and cannot be deleted; restaurants may add their own.
14. **Scope limits.** No ordering, cart or checkout; modifier minimum/maximum selections are shown as information
    only. No new plan feature. Reordering uses up/down buttons and native drag-and-drop (Alpine), no new JavaScript
    dependency.

## Implementation notes and other deviations from SRS §07.4

- **Additional columns:** `public_id` (ULID, used in URLs) on menus' child records that are addressed from the UI
  (categories, items, variants, modifier groups and options); `menus.archived_at`; `description` on translation
  rows; `dietary_tags.is_default` and `code`; `sort_order` on pivots that are ordered.
- **Nullable branch prices:** `menu_item_branches.price_override` and `variant_branch_prices.price` are nullable so a
  row can switch an item or size off at a branch without changing its price. A row that overrides nothing is
  deleted.
- **Events:** SRS §10 names `MenuPublished` and `MenuItemUpdated`. `MenuUpdated` is added for menu-level changes
  (details, branches, schedule, categories, lifecycle). All three dispatch after commit and invalidate the cache.
- **Allergen seeding:** the global allergen list is inserted by `MenuReferenceSeeder` (part of `ProductionSeeder`),
  which only adds missing rows.
- **Cache:** one version key per restaurant (`tenant:{id}:menus:version`); every menu event replaces it, so all
  cached views (per menu, branch and language) for that restaurant become unreachable at once.

## Consequences

- Phase 07 can render public pages from `MenuAvailabilityService::resolve()` / `publicMenu()` without new queries
  per item; drafts and archived menus can never reach customers through these methods.
- Item edits show in every menu that uses the item; there is no per-menu item copy. Restaurants that need different
  prices per menu must create separate items (or use branch prices).
- Live edits on published menus mean customers may see a half-finished change; versioned drafts can be added later
  if restaurants ask.
- The JSON translations on small names cannot be queried per language; that is acceptable because they are only
  displayed.
