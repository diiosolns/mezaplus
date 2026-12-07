# Phase 05 handover

- **Base:** `main` @ `acf2219407f7c11b70fbfa9fa92f01e8daa88603` (Phase 04 merged, PR #4)
- **Branch:** `phase/05-restaurant-setup` (head SHA reported at Gate A and in the PR)
- **Status:** ready for review, not pushed, not merged.

## Completed
- **Restaurant profile:** customer-facing name, description, phone, email, https website, timezone; social links
  (6 networks, https on their own hosts).
- **Branding:** logo and cover uploads (safe pipeline, WebP, private storage, member-only serving); main colour and
  theme on every plan; accent colour, layout and font with `branding.advanced`; Livewire editor with live preview;
  cached `PublicBranding` DTO with contrast-safe text colour; downgrades keep values and fall back to defaults.
- **Branches:** location (latitude/longitude) with an "Open in maps" check; weekly hours (up to 3 periods a day,
  overnight periods, 24-hour days) and date exceptions in the restaurant timezone; "open now" indicator; deletion
  blocked while tables exist.
- **Tables:** add one or a range, edit, activate/deactivate, delete; numbers unique per branch regardless of case
  (also under concurrency); branch-scoped staff limited to their branches.
- **Onboarding:** registration creates profile and branding with the existing branch and draft menu (no
  duplicates); `/setup` readiness checklist (blocking and recommended items) and dashboard checklist with progress.
- **UI:** Restaurant setup, Settings, Branding, Hours, Tables; English and Swahili; mobile layouts.
- **Audit:** every profile, branding, image, hours and table change.

Details: implementation.md and ADR-0015.

## Dependencies introduced
None. No new Composer or npm packages. PHP GD with JPEG, PNG and WebP support is now required (it was already listed
as a hosting prerequisite).

## Migration and rollback
**Upgrade** (see docs/deployment.md, "Upgrading a Phase 04 installation to Phase 05"):
1. Back up the database and `storage/app/private`.
2. Check GD WebP/JPEG/PNG support and PHP upload limits (≥ 5 MB).
3. Deploy the code; `php artisan migrate --force` — 4 additive migrations, 7 new tables; no existing table changes.
4. No seeder or backfill: existing restaurants get a profile (named after the restaurant) and default branding on
   first use.
5. `php artisan optimize`.

**Rollback:**
- **Code:** redeploy the Phase 04 release; it ignores the new tables and files.
- **Schema:** only where no real data exists, `php artisan migrate:rollback --step=4` drops the 7 tables; then delete
  `storage/app/private/tenants/*/media`. With real data, restore the pre-deployment backups instead.

## Local verification
```bash
git checkout phase/05-restaurant-setup
composer install && npm ci && npm run build
php artisan migrate
DB_USERNAME=... DB_PASSWORD=... php vendor/bin/phpunit            # expect OK (451 tests)
php vendor/bin/phpunit tests/Feature/Restaurant                    # 56 tests
vendor/bin/pint --test
php -r 'var_dump(gd_info()["WebP Support"]);'                      # bool(true)
php artisan serve
```

To try it manually:
1. Sign in as a restaurant owner and open **Restaurant setup**: the required items are listed.
2. **Settings:** set a phone or email and the timezone; add an Instagram link (try `http://…` or another site: refused).
3. **Branding:** upload a logo (≥ 128×128) and a cover (≥ 800×300); try an SVG or a renamed text file (refused).
   Change the main colour and watch the preview; **Save branding**. On Starter the advanced fields are locked.
4. **Branches → Hours:** set Friday 18:00–02:00 (overnight) and a special date; the "open now" box follows the
   restaurant timezone.
5. **Branches → Tables:** add T1–T12 with **Add several tables**, then try adding `t1` (refused as a duplicate).
6. Back on **Restaurant setup**: everything required is done.

## Known issues and follow-ups
1. **No public rendering yet:** the public menu, public logo/cover route and opening hours on the customer page
   arrive in Phase 07 (`PublicBranding`, `BranchHoursService::isOpenAt()` / `periodsOn()` are ready).
2. **Table deletion and QR codes:** Phase 07 must refuse deleting a table that has QR codes (deactivate instead);
   the hook is `TableService::delete()`.
3. **Image formats:** HEIC (iPhone default) is not accepted; most phones convert to JPEG when uploading through a
   browser. Revisit if restaurants report it.
4. **Time inputs** use the browser's native control, which shows 12- or 24-hour format by the device's locale.
5. **Inherited:** no Content-Security-Policy for pages yet (image responses have their own); trusted proxies need
   configuring for production; owner MFA in Phase 12; merged remote branches `phase/01`–`phase/04` still to be
   deleted in the GitHub UI.

## Phase 06 (Digital menu management) prerequisites (not implemented)
- **Merge:** Phase 05 merged to `main`, with CI green on MySQL 8.0 and MariaDB 10.11.
- **Reuse the draft menu:** every restaurant already has one draft `menus` row from registration (Phase 02); build
  on it rather than creating another. Menus are tenant-owned with `(tenant_id, id)`.
- **Tables (additive, SRS §07.4):** categories, items, variants, modifiers, translations, menu–branch links and
  schedules, each tenant-owned with composite FKs to `menus (tenant_id, id)` and, for branch availability,
  `branches (tenant_id, id)`.
- **Permissions:** use the existing `menus.view/create/update/delete/publish` codes in `PermissionCatalog` (Menu manager role); branch-specific
  availability must respect `tenant.branch` / `TenantAccessService::can()` with the branch.
- **Plan limit:** `menu_items.limit` exists in `config/features.php`; register a counter with
  `FeatureAccessService::registerCounter('menu_items.limit', …)` and call `reserve()` inside the create/activate
  transaction.
- **Item photos:** reuse `MediaService` — add `MediaPurpose` cases (e.g. `item`) with sizes in `config/media.php`;
  reference `media_assets (tenant_id, id)` with composite FKs; delete replaced assets through the service. Owner
  decision: photo size, count per item, and whether photos count against a storage quota.
- **Publishing:** add a readiness item with `PublishReadinessService::extend()` ("menu has items", blocking) and
  refuse to publish while `check()->ready()` is false; publishing must also respect
  `SubscriptionService::publicMenuVisible()`.
- **Branding:** the menu editor's preview can reuse `partials/branding-preview` and `PublicBranding` (layout
  `list/grid/compact`, font stack, colours).
- **Prices:** `DECIMAL(18,2)` strings and `Money::format()` in the restaurant currency (TZS default); no floats.
- **Owner decisions needed:** required item fields; whether categories may nest; variant/modifier pricing rules;
  translation model (EN/SW per field); per-branch prices or only availability; scheduled menus.
