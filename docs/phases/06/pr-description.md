# Phase 06: Digital menu management

Implements MezaPlus Phase 06 per SRS v1.0 §04, §07.4 and §08–§11 (menu parts). Base: `main` @ `28d12e2`.
Decisions are recorded in ADR-0016 (owner approved all 14).

## Summary
- **Menus:** draft → published → archived (unpublish, restore, delete rules); EN/SW translations; branch
  assignment; weekly schedules in the restaurant timezone (overnight windows); publish validation; staff-only preview.
- **Categories:** two levels in the same menu, no cycles; drag-and-drop or arrow ordering; image; on/off.
- **Item library:** items shared across menus and categories; translations, base price, sizes, up to 4 photos,
  featured, preparation time, active/hidden/archived, duplicate.
- **Add-ons, dietary tags, allergens:** modifier groups/options with extra prices (min/max as information only);
  5 default tags plus custom; the 14 major allergens.
- **Branch overrides:** item and size prices and availability per branch, sold-out switch, Availability screen.
- **Services:** `MenuService`, `MenuAvailabilityService`, `MenuPricingService` (+ category, item, modifier, tag,
  override services); events `MenuPublished`, `MenuUpdated`, `MenuItemUpdated` after commit; menu cache per
  restaurant, branch and locale that expires at schedule boundaries.
- **Livewire:** `MenuBuilder`, `MenuItemForm`, `CategorySorter`, `AvailabilityManager`.
- **Limits and access:** `menu_items.limit` (non-archived items) under the restaurant lock; existing `menus.*`
  permissions; shared menu changes need all-branch scope; branch-scoped staff manage only their branches'
  availability. "Menu has items" added to Restaurant setup.
- **Schema:** 5 additive migrations — 19 tables and `menus.archived_at`; composite tenant foreign keys throughout.

## Evidence
- `phpunit`: **OK (479 tests, 4,128 assertions)** on MariaDB 10.11, random order (28 new tests).
- Pint clean; `composer validate --strict` OK; Composer and npm audits clean; `npm run build` OK; lockfiles unchanged.
- Throwaway DB: fresh migrate, `ProductionSeeder` twice (idempotent), rollback of the 5 migrations and re-apply.
- Upgrade on a copy of the Phase 05 dev data: migrations applied, data kept.
- `route:cache`, `config:cache` OK.
- Screenshots: `docs/phases/06/screenshots/` (11). Full report: `docs/phases/06/test-report.md`.

## Upgrade note
Back up the database and `storage/app/private`; `php artisan migrate --force`;
`php artisan db:seed --class=ProductionSeeder --force` (allergens); `php artisan optimize`.

## SRS deviations for review (ADR-0016)
1. Sizes, modifier groups/options and custom dietary tags store translations in a JSON column instead of
   translation tables.
2. Extra columns: `public_id` on UI-addressed records, `menus.archived_at`, `dietary_tags.code`/`is_default`, pivot
   `sort_order`; nullable branch prices so a row can only switch availability.
3. `MenuUpdated` event added beside `MenuPublished` and `MenuItemUpdated`.

## Not included
- Ordering, cart, checkout (out of scope).
- Public menu pages, public image route, QR codes (Phase 07; prerequisites in `docs/phases/06/handover.md`).
- Menu versioning. No deployment, no live messages or charges.

🤖 Generated with [Claude Code](https://claude.com/claude-code)

https://claude.ai/code/session_011mrd7brQZL2ovXrDYbacDT
