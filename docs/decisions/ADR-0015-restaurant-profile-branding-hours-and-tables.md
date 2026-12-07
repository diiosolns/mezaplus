# ADR-0015: Restaurant profile, branding, opening hours, tables and media

- Status: Accepted. The owner approved all 12 Phase 05 decisions on 2026-12-07.
- Scope: SRS §03 (restaurant configuration and onboarding), §07.3 (restaurant tables), §08 (permissions), §09.2
  (workspace routes), §10 (services), §11 (UI), §12 (uploads).

## Context

Before a restaurant can publish a menu (Phase 06) and print table QR codes (Phase 07), it needs a public identity
(name, description, contacts, social links, logo, cover, colours), branches with addresses and opening hours, and
tables. Phase 02 already created the restaurant, its primary branch and a draft menu at registration; Phase 04 added
plan features (`branding.advanced`) and limits (`branches.limit`).

Uploads are the main new risk: images come from restaurant staff, will later be shown to the public, and must never
be executable, leak metadata (GPS), cross restaurants or exhaust memory.

## Decision

1. **Permissions — no new codes.** Hours and tables use `branches.view` (list tables) and `branches.update` (manage),
   always with the `tenant.branch` scope, so branch-limited staff only reach their branches. The profile, contacts,
   timezone and social links use `settings.manage`; logo, cover, colours, theme, layout and font use
   `branding.manage`.
2. **Plan gating.** Basic branding on every plan: logo, cover, primary colour, theme. `branding.advanced` adds the
   secondary colour, layout and font. After a downgrade the saved values are kept, the editor locks them, and the
   public branding DTO uses the defaults until the feature returns.
3. **Allowlists only.** Colours `#rrggbb` (3-digit input expanded), with the text colour on the primary computed for
   contrast (black/white, WCAG luminance). Themes `auto/light/dark`; layouts `list/grid/compact`; fonts are system
   stacks only (`system`, `serif`, `rounded`, `condensed`) — no web-font downloads, no free CSS.
4. **Uploads.**
   - JPEG, PNG or WebP only, by **content** (`finfo` plus `getimagesize` agreement), up to 5 MB
     (`MEDIA_MAX_UPLOAD_KB`). SVG and GIF are refused.
   - Decompression guard before decoding: at most 6000 px per side and 24 MP.
   - Logo at least 128×128, stored within 512×512; cover at least 800×300, stored within 1920×1080.
   - Every image is decoded with GD, JPEG EXIF orientation applied, and **re-encoded as WebP** (quality 82), which
     drops EXIF/GPS and any appended payload. The original bytes are never stored.
   - No storage quota (each restaurant has at most one logo and one cover; replaced images are deleted).
   - `throttle:uploads`: 20 a minute per user.
5. **Storage and serving.** Private disk (`MEDIA_DISK`, default `local` = `storage/app/private`), path
   `tenants/{tenant public_id}/media/{ulid}.webp`. Files are served only by `GET /app/{tenant}/media/{public_id}` to
   members of that restaurant, with `Content-Type: image/webp`, `nosniff`, `Content-Security-Policy: default-src
   'none'; sandbox`, private caching and an ETag. Another restaurant's id is 404. Laravel's `/storage/{path}` route
   for the local disk serves signed URLs only and MezaPlus never signs one. Phase 07 adds a public route for the
   published logo and cover.
6. **Opening hours.**
   - Local times in `tenants.timezone`, editable in Settings (validated against PHP's timezone list).
   - Up to 3 periods per day; no overlaps, checked across the whole week including overnight spill (Sunday night
     into Monday).
   - `closes <= opens` means the period runs past midnight; equal times mean 24 hours.
   - A date exception (closed, or special times, with a note) **replaces** that date's hours, including the previous
     night's spill into it.
7. **Tables.**
   - Number: free text up to 20 characters, unique per branch regardless of case (DB unique index under the
     case-insensitive `utf8mb4_unicode_ci` collation; the service pre-checks and maps a lost race to the same error).
   - Capacity 1–100, optional; name optional; status `active/inactive`.
   - Delete is allowed; Phase 07 must refuse deleting a table that has QR codes (deactivate instead). A branch that
     has tables cannot be deleted (service check and FK `restrict`).
   - No plan limit. Range creation up to 100 tables at a time.
8. **Publish readiness.**
   - Blocking: restaurant approved and active, subscription not restricted, display name, an active branch with
     opening hours, a phone or email.
   - Recommended: logo, cover, description, tables.
   - `PublishReadinessService::extend()` lets Phase 06 add "menu has items"; menu publishing must refuse while
     `ready()` is false.
9. **Social links.** Facebook, Instagram, TikTok, X, YouTube, WhatsApp; `https` only, no credentials or port, host
   equal to (or a subdomain of) the network's own hosts (for example `wa.me` or `whatsapp.com` for WhatsApp, `x.com` or `twitter.com` for X).
   Look-alike hosts such as `instagram.com.evil.example` are refused.
10. **Location.** Latitude and longitude are typed by hand (both or neither, 7 decimals) and validated; no map
    provider or API key. The branch form offers an "Open in maps" link (OpenStreetMap) to check them.
11. **Reuse.** Registration creates the profile (display name = restaurant name) and default branding in the same
    transaction as the primary branch and draft menu; nothing is duplicated. Restaurants registered before Phase 05
    get both lazily on first use, so no backfill command is needed.
12. **Public branding DTO.** `BrandingService::publicBranding()` returns `PublicBranding` (name, description, logo and
    cover references, colours with contrast text, theme, layout, font stack, contacts, social links), cached per
    tenant and advanced flag and cleared after commit. Phase 07 renders it; Phase 05 only previews it.

## Schema changes against SRS §07.3 (owner approved)

- `restaurant_profiles.logo_media_id` / `cover_media_id` replace `logo_path` / `cover_path`. They reference
  `media_assets (tenant_id, id)` through composite foreign keys, so a profile can never point at another
  restaurant's file, and a referenced asset cannot be deleted.
- `media_assets` gains `public_id`, `width`, `height`, `checksum` (SHA-256) and `purpose`.
- `restaurant_tables` gains `public_id` and a `(tenant_id, id)` unique key for Phase 07 QR codes;
  `branch_hour_exceptions` gains `public_id` and `note`.
- Closed days are stored as one `branch_hours` row with `is_closed = 1`.

## Consequences

- Image handling depends on PHP GD with JPEG, PNG and WebP support (docs/deployment.md). Imagick is not used.
- Private images must be backed up with the database (`storage/app/private`).
- The public menu (Phase 07) must use `PublicBranding`, `BranchHoursService::isOpenAt()` / `periodsOn()` and add
  its own public, cache-friendly image route for published logos and covers only.
- Phase 06 menu item photos can reuse `MediaService` by adding `MediaPurpose` cases and `config/media.php` sizes.
