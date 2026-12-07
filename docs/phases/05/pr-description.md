# Phase 05: Restaurant profiles, branding, branches and tables

Implements MezaPlus Phase 05 per SRS v1.0 §03, §07.3 and §08–§12 (restaurant setup parts). Base: `main` @ `acf2219`.
Decisions are recorded in ADR-0015 (owner approved all 12).

## Summary
- **Profile (Settings):** customer-facing name, description, phone, email, https website, restaurant timezone;
  social links for 6 networks (https on each network's own host only).
- **Branding:** logo and cover; main colour and theme on every plan; accent colour, layout and font with
  `branding.advanced` (kept but not applied after a downgrade); Livewire `BrandingEditor` with live preview and
  automatic readable text colour; cached `PublicBranding` DTO for Phase 07.
- **Uploads (`MediaService`):** JPEG/PNG/WebP by real content, ≤ 5 MB, ≤ 6000 px / 24 MP; re-encoded to WebP with
  EXIF orientation applied and metadata/payloads dropped; private storage `tenants/{id}/media/{ulid}.webp`;
  served only to members (nosniff, sandbox CSP); `throttle:uploads`. SVG/GIF refused.
- **Branches:** latitude/longitude; weekly hours (≤ 3 periods a day, overnight, 24 h) and date exceptions in the
  restaurant timezone; "open now"; a branch with tables cannot be deleted.
- **Tables:** single and range creation, edit, status, delete; numbers unique per branch regardless of case, also
  under concurrent requests; branch scope enforced.
- **Onboarding:** registration creates profile and branding with the existing branch and draft menu; `/setup`
  readiness (blocking and recommended items, extendable by Phase 06).
- **Permissions:** no new codes — `settings.manage`, `branding.manage`, `branches.view/update` + `tenant.branch`.
- **UI (EN/SW):** Restaurant setup, Settings, Branding, Hours, Tables; mobile layouts.

## Evidence
- `phpunit`: **OK (451 tests, 3,582 assertions)** on MariaDB 10.11, random order (56 new tests in
  `tests/Feature/Restaurant`).
- Pint clean; `composer validate --strict` OK; Composer and npm audits clean; `npm run build` OK; lockfiles unchanged.
- Throwaway DB: fresh migrate + seed; rolling back the 4 migrations and re-applying works.
- Upgrade on a copy of the Phase 04 dev data: migrate, rollback, re-migrate; counts unchanged; existing restaurants
  get their profile on first use.
- `route:cache`, `config:cache` OK.
- Screenshots: `docs/phases/05/screenshots/` (12). Full report: `docs/phases/05/test-report.md`.

## Upgrade note
Back up the database and `storage/app/private`; make sure PHP GD supports WebP/JPEG/PNG and uploads of 5 MB; then
`php artisan migrate --force` and `php artisan optimize`. No seeder or backfill is needed.

## SRS deviations for review (ADR-0015)
1. `restaurant_profiles.logo_media_id` / `cover_media_id` (composite FKs to `media_assets`) replace `logo_path` /
   `cover_path`.
2. `media_assets` adds `public_id`, `purpose`, `width`, `height`, `checksum`; `restaurant_tables` and
   `branch_hour_exceptions` add `public_id`; exceptions add `note`.
3. Tables reuse `branches.*` permissions instead of new codes.

## Not included
- Public menu, public image route, opening hours for customers, QR codes (Phase 07).
- Menus and menu items (Phase 06; prerequisites in handover.md).
- Map provider, storage quotas, custom domains. No deployment, no live messages or charges.

🤖 Generated with [Claude Code](https://claude.com/claude-code)

https://claude.ai/code/session_011mrd7brQZL2ovXrDYbacDT
