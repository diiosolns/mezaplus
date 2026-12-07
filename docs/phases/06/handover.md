# Phase 06 handover

- **Base:** `main` @ `28d12e2b8c235955ea5e55046f79220e0ccc09f7` (Phase 05 merged, PR #5)
- **Branch:** `phase/06-digital-menu` (head SHA reported at Gate A and in the PR)
- **Status:** ready for review, not pushed, not merged.

## Completed
- **Menus:** draft → published → archived with unpublish, restore and delete rules; EN/SW translations; branch
  assignment (none = every branch); weekly schedules in the restaurant timezone; publish validation (errors block,
  missing translations warn); staff-only preview in both languages.
- **Categories:** two levels, same menu, no cycles; drag-and-drop or arrow ordering; image; on/off switch.
- **Item library:** items shared across menus and categories; translations; base price; sizes; up to 4 photos with
  a main photo; featured flag; preparation time; active/hidden/archived; duplicate; delete.
- **Add-ons, dietary tags, allergens:** modifier groups and options with extra prices; 5 default tags per
  restaurant plus custom tags; the 14 major allergens.
- **Branch overrides:** item and size prices and availability per branch, sold-out switch, Availability screen,
  branch-scoped staff limited to their branches.
- **Services and caching:** `MenuService`, `MenuAvailabilityService`, `MenuPricingService` and companions;
  after-commit events; menu cache per restaurant, branch and locale that expires at schedule boundaries.
- **Limits and readiness:** `menu_items.limit` enforced under the restaurant lock (also under concurrency); "Menu has
  items" added to Restaurant setup.
- **UI:** Menus, menu builder, preview, Menu items, item form, Add-ons, Availability; English and Swahili; mobile
  layouts. **Audit:** every menu change (`menu.*`).

Details: implementation.md and ADR-0016.

## Dependencies introduced
None. No new Composer or npm packages.

## Migration and rollback
**Upgrade** (see docs/deployment.md, "Upgrading a Phase 05 installation to Phase 06"):
1. Back up the database and `storage/app/private`.
2. Deploy the code; `php artisan migrate --force` — 5 additive migrations: 19 new tables and `menus.archived_at`.
3. `php artisan db:seed --class=ProductionSeeder --force` — adds the 14 allergens (idempotent).
4. No backfill: existing restaurants get default dietary tags on first use; their draft menus are kept.
5. `php artisan optimize`.

**Rollback:**
- **Code:** redeploy the Phase 05 release; it ignores the new tables.
- **Schema:** only where no real data exists, `php artisan migrate:rollback --step=5`; then delete menu photos from
  `storage/app/private/tenants/*/media`. With real data, restore the pre-deployment backups instead.

## Local verification
```bash
git checkout phase/06-digital-menu
composer install && npm ci && npm run build
php artisan migrate && php artisan db:seed --class=ProductionSeeder
DB_USERNAME=... DB_PASSWORD=... php vendor/bin/phpunit            # expect OK (479 tests)
php vendor/bin/phpunit tests/Feature/Menu                          # 24 tests
vendor/bin/pint --test
php artisan serve
```

To try it manually:
1. Sign in as a restaurant owner; open **Menus** and try **Publish** on the draft: the missing items are listed.
2. **Menu items → Add item:** name, price `15,000`, a photo, two sizes, a dietary tag and an allergen.
3. **Menus → Open:** add a category and a subcategory, drag to reorder, add the item, then **Preview** (switch to
   Swahili in the preview).
4. **Publish**; then **Availability:** set a branch price and mark the item sold out at one branch.
5. **Schedule:** set 06:00–11:00 only; outside those hours the menu is not returned by `MenuAvailabilityService`.
6. Sign in as a staff member limited to one branch: menus are read-only, availability only for that branch.

## Known issues and follow-ups
1. **No public menu yet:** customers cannot see menus until Phase 07; the preview is staff-only.
2. **No versioning:** edits to a published menu are live at once (ADR-0016 §8).
3. **Modifier min/max** are information only (no ordering).
4. **Inherited:** no page Content-Security-Policy yet; trusted proxies to configure for production; owner MFA in
   Phase 12; merged remote branches `phase/01`–`phase/05` still to be deleted in the GitHub UI.

## Phase 07 (QR and customer portal) prerequisites (not implemented)
- **Merge:** Phase 06 merged to `main`, with CI green on MySQL 8.0 and MariaDB 10.11.
- **QR flow (SRS):** `/q/{token}` resolves tenant, branch and table (or campaign), records a scan, resolves the
  active menu and redirects to the public menu. Tokens must be random, unguessable and permanent.
- **Public routes** in `routes/customer.php` (empty today): `/r/{tenant}`, `/r/{tenant}/menu`, `/menu/{menu}`,
  `/items/{item}`, addressed by public ids or slugs, never internal ids.
- **Tables (additive):** `qr_codes`, `qr_scan_events`, `visitor_sessions`, tenant-owned with composite FKs to
  `branches`/`restaurant_tables (tenant_id, id)`.
- **Menus:** use only `MenuAvailabilityService::resolve()` and `publicMenu()` — they never return drafts or archived
  menus and already check the restaurant status, subscription, branch and schedule. `MenuViewBuilder` gives the
  display array; the cache is invalidated by the Phase 06 events. Without a branch, `resolve()` returns menus offered
  at every branch.
- **Images:** add a public media route for `menu_item`, `category`, `logo` and `cover` purposes that serves only
  assets referenced by a published, visible record (no listing, no other purposes), with cache headers.
- **Tables and QR:** `TableService::delete()` must refuse a table that has QR codes (deactivate instead).
- **Plan limit:** register the `qr_codes.limit` counter with `FeatureAccessService::registerCounter()` and
  `reserve()` inside the create transaction.
- **Restricted mode:** respect `billing.restricted.public_menu_during_grace` / `public_menu_when_restricted`
  (already applied through `SubscriptionService::publicMenuVisible()` in `MenuAvailabilityService`).
- **Branding:** render with `BrandingService::publicBranding()` (`PublicBranding` DTO: colours, layout, font) and
  opening hours with `BranchHoursService::isOpenAt()` / `periodsOn()`.
- **Abuse controls:** rate-limit scans and public pages; no personal data in scan events without an owner decision.
- **Owner decisions needed:** QR token format and printing (PDF/PNG sizes); whether scans count per table or per
  branch; visitor session lifetime and cookie consent; campaign QR codes now or in Phase 08; public URL style
  (slug vs public id).
