# Phase 05 implementation

Decisions: [ADR-0015](../../decisions/ADR-0015-restaurant-profile-branding-hours-and-tables.md). Base `acf2219`.

## Schema (4 additive migrations, `2026_12_09_100100`–`100400`)
| Migration | Tables |
|---|---|
| 100100 | `media_assets` (public id, purpose, private disk path, WebP mime, size, width/height, SHA-256 checksum, alt text, uploader; unique `(tenant_id, id)`) |
| 100200 | `restaurant_profiles` (one per tenant; display name, description, contacts, website; `logo_media_id` / `cover_media_id` with composite FKs to `media_assets`), `restaurant_branding` (one per tenant; colours, theme, layout, font), `restaurant_social_links` (one per platform) |
| 100300 | `branch_hours` (ISO weekday, opens/closes, closed flag), `branch_hour_exceptions` (per date, unique per branch); composite FKs to `branches`, cascade |
| 100400 | `restaurant_tables` (public id, number unique per branch, name, capacity, status; composite FK to `branches`, restrict) |

No existing table changes. Details: [docs/database/schema.md](../../database/schema.md).

## Code
- **Enums** `app/Enums/Restaurant`: `BrandTheme`, `BrandLayout`, `BrandFont` (system font stacks), `MediaPurpose`
  (logo, cover), `SocialPlatform` (labels, allowed hosts, `allows()`), `TableStatus`.
- **Models:** `Media\MediaAsset`; `Restaurant\RestaurantProfile`, `RestaurantBranding`, `SocialLink`, `BranchHour`,
  `BranchHourException`, `RestaurantTable` (all `BelongsToTenant`); `Branch` gains `hours()`, `hourExceptions()`,
  `tables()`.
- **Services:**
  - `Media\MediaService` — `store()` (checks, decode, orientation, fit, WebP, private write, DB row, audit) and
    `delete()` (file removed after commit). Settings in `config/media.php`.
  - `Restaurant\RestaurantProfileService` — lazy profile, profile/timezone update, social links, logo/cover replace
    and remove, public cache invalidation after commit.
  - `Restaurant\BrandingService` — allowlisted update with plan gating, `publicBranding()` (cached DTO),
    `build()` for previews, colour normalisation and WCAG contrast helpers.
  - `Restaurant\BranchHoursService` — `replaceWeek()` (validation, circular-week overlap check, branch row lock),
    exceptions, `periodsOn()`, `isOpenAt()`, `week()`.
  - `Restaurant\TableService` — create, range (≤ 100), update, status, delete; duplicate pre-check plus unique-index
    mapping to `DuplicateTableNumber`.
  - `Restaurant\PublishReadinessService` (scoped) — readiness items; `extend()` for later phases.
  - `Tenancy\BranchService` — latitude/longitude (both or neither), deletion blocked with tables.
  - `Tenancy\TenantRegistrationService` — creates profile and branding in the registration transaction.
- **DTOs** `app/DTOs/Restaurant`: `PublicBranding` (with `cssVariables()`), `PublishReadiness`, `ReadinessItem`.
- **Exceptions** `app/Exceptions/Restaurant`: `UnsafeUpload`, `RestaurantRuleViolation` (with field),
  `DuplicateTableNumber`.
- **HTTP:** controllers `Tenant\MediaController`, `SetupController`, `RestaurantSettingsController`,
  `BrandingController`, `BranchHoursController`, `TableController`; request `UpdateRestaurantProfileRequest`;
  `StoreBranchRequest` validates coordinates; `throttle:uploads` (20/min/user). Routes in
  [docs/routes.md](../../routes.md).
- **Livewire:** `Tenant\BrandingEditor` (live preview, re-checks `branding.manage` and the tenant on every request);
  `Tenant\SetupChecklist` now driven by readiness, with a progress bar.
- **Views:** `tenant/setup`, `tenant/settings/edit`, `tenant/branding/edit`, `livewire/tenant/branding-editor`,
  `partials/branding-preview`, `tenant/branches/hours`, `tenant/tables/{index,_fields,edit}`; branch form and list
  updated (location, Hours and Tables links, table counts).
- **Navigation:** Restaurant setup and Settings (`settings.manage`), Branding (`branding.manage`).
- **Translations:** every new string in `lang/sw.json`.
- **Config:** `config/media.php`; `.env.example` adds `MEDIA_DISK`, `MEDIA_MAX_UPLOAD_KB`.

## Security notes
- Uploads: type by content, never by name or browser; SVG/GIF refused; pixel guard before decoding; re-encoding
  removes EXIF/GPS and appended payloads (polyglot test); stored outside the web root with random names; served as
  `image/webp` with `nosniff` and a sandbox CSP; another restaurant's image is 404; the framework's `/storage` route
  needs a signature MezaPlus never issues.
- Branding values are allowlisted; the preview and DTO only emit validated colours and fixed font stacks, and all
  text is escaped (test with a `<script>` name).
- Every change is audited (`restaurant.*`, `media.*`, `branch.hours_*`, `table.*`).
- Permissions are enforced on routes, in controllers/policies and in Livewire actions; branch-scoped staff are
  limited to their branches (`tenant.branch`).

## Dependencies
None added, upgraded or removed. `composer.lock` and `package-lock.json` unchanged. Uses the bundled PHP GD extension.
