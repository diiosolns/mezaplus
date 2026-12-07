# Phase 05 plan: Restaurant profiles, branding, branches and tables

- **SRS:** §03 (restaurant configuration, onboarding progress), §07.3 (profiles, branding, branches, hours,
  tables, social links, media), §08 (permissions), §09.2 (workspace routes), §10 (services, DTOs), §11 (UI), §12
  (uploads).
- **Base:** `main` @ `acf2219407f7c11b70fbfa9fa92f01e8daa88603` (Phase 04 merged, PR #4).
- **Branch:** `phase/05-restaurant-setup`.
- **Decisions:** the owner approved all 12 recommendations on 2026-12-07. They are recorded in
  [ADR-0015](../../decisions/ADR-0015-restaurant-profile-branding-hours-and-tables.md).

## Scope
1. **Schema (additive, 4 migrations, 7 tables):** `media_assets`, `restaurant_profiles`, `restaurant_branding`,
   `restaurant_social_links`, `branch_hours`, `branch_hour_exceptions`, `restaurant_tables`. `branches` is extended
   in code only (it already had address, latitude/longitude and phone).
2. **Media:** `MediaService` — real-content type check, size and pixel limits, GD re-encode to WebP (metadata and
   payloads dropped), private tenant-separated storage, authorised member-only serving.
3. **Profile and branding:** display name, description, contacts, website, timezone, social links, logo, cover;
   allowlisted colours, theme, layout, font; advanced branding by plan; Livewire `BrandingEditor` with live preview;
   cached `PublicBranding` DTO for Phase 07.
4. **Branches:** location (latitude/longitude) validation; weekly hours with split and overnight periods and
   date exceptions in the restaurant timezone; deletion blocked while tables exist.
5. **Tables:** number unique per branch (case-insensitive, race-safe), capacity, status; single and range
   creation; branch-scoped access.
6. **Onboarding:** registration creates the profile and branding (reusing the Phase 02 branch and draft menu);
   `PublishReadinessService` (blocking and recommended items, extendable); `SetupChecklist` and `/setup`.
7. **UI (EN/SW):** Restaurant setup, Settings, Branding, branch Hours and Tables screens; navigation by permission.
8. **Tests:** uploads (unsafe files, limits, metadata, polyglots, isolation, serving), hours (overnight, timezone,
   exceptions, validation), tables (duplicates, ranges, scope), branding and profile (plan gating, downgrade,
   escaping, Livewire authorization), end-to-end setup, MySQL concurrency for table numbers.
9. **Docs:** ADR-0015, reference docs, owner guide, phase records, screenshots.

## Out of scope
Menus and menu items (Phase 06); public menu, public image route, QR codes (Phase 07); map providers; custom
domains; storage quotas.

## Risks
- GD must have WebP support on the production host (checked in the deployment steps).
- Private images now need backing up with the database.
