# Phase 02 implementation

## Data (9 additive migrations, `2026_12_06_100100` … `100900`)
`tenants`, `tenant_settings`, `permissions`/`roles`/`role_permissions`, `platform_user_roles`, `tenant_memberships`,
`membership_roles`, `branches`, `menus`, `activity_logs`. Details: docs/database/schema.md.
Database-level guards: composite FK from `membership_roles` to `tenant_memberships (tenant_id, id)`; generated
`roles.tenant_key` for a NULL-safe unique key; generated `branches.primary_tenant_id` for one primary branch per tenant;
`RESTRICT` on tenant FKs (no cascading deletion of restaurants).

## Tenancy core
- `App\Support\TenantContext` (scoped singleton): `set`, `setMembership`, `clear`, `has`, `tenant`, `tenantOrFail`,
  `id`, `membership`, `run(tenant, callback)` (restores the previous context), permission memo, `cacheKey`.
- `BelongsToTenant` + `TenantScope`: no context → no rows; auto-fill and enforce `tenant_id`; immutable `tenant_id`;
  explicit `acrossTenants()` for platform/onboarding code.
- `TenantResolver` resolves a slug (unscoped) and the user's active membership.
- Middleware: `ResolveTenant` (404 for unknown slug), `EnsureTenantMembership` (404 for non-members),
  `EnsureTenantActive` (`:setup` lets owners into pending restaurants; 403 `tenant.unavailable` otherwise).
  Registered as Livewire persistent middleware; `ResolveTenant` precedes `SubstituteBindings`.
- `TrackRequestContext` clears the context at the start of every request; queue events clear it around every
  non-sync job. `Jobs\Concerns\TenantAware` + `Jobs\Middleware\WithTenantContext` restore an explicit tenant.
- `Livewire\Concerns\TenantAware`: locked tenant public id, re-validated on every hydrate.
- `Support\Tenancy\TenantCache` (`tenant:{id}:…`), `Support\Tenancy\TenantSlug` (normalise, validate, suggest).

## Access (ADR-0010)
- `PermissionCatalog`: 6 platform codes (`platform.*`), 47 restaurant codes; platform roles owner/administrator/support;
  restaurant system roles owner, manager, branch_manager, menu_manager, marketing_manager, waiter, cashier, analyst,
  read_only. Seeded idempotently by `AccessCatalogSeeder` (from `ProductionSeeder`).
- `Gate::before` dispatches by code scope; unknown codes fall through (denied unless another gate allows).
- `PlatformAccessService` (active + verified users only; grant/revoke audited; last Owner cannot be revoked, under a row lock).
- `TenantAccessService` (owner membership = all restaurant codes; otherwise via `membership_roles`).
- `EnsurePlatformUser` now checks `platform.access`. `app/Support/PlatformAccess.php` removed.
- Commands: `mezaplus:create-platform-admin --role=`, `mezaplus:platform:role grant|revoke`,
  `mezaplus:platform:bootstrap-owners`.

## Onboarding and lifecycle (ADR-0012)
- `/register` (guest or signed-in; `throttle:registration` 10/hour/IP; honeypot; terms confirmation; live slug
  suggestion via `window.mezaplusSlugify`, server is authoritative).
- `TenantRegistrationService::register()` — one transaction: lock-free uniqueness checks + unique indexes, tenant,
  settings (`onboarding.plan_intent`, `onboarding.source`, `onboarding.registered_by`), owner user (new or existing),
  owner membership with Owner role, primary branch, draft menu, audit row. `TenantRegistered` after commit →
  queued `NotifyPlatformOfTenantRegistration` (mail to the platform support address).
- `TenantStatusService::transition()` — `lockForUpdate`, validates against the locked row's status
  (`pending→active|archived`, `active→suspended|archived`, `suspended→active|archived`), stamps timestamps, audits,
  `TenantStatusChanged` after commit.
- Platform: `/platform/tenants` (Livewire `TenantTable`: search, status filter, 15/page), show page with status
  actions and reason, create form (pending or active; existing or new owner).
- Workspace: `/app/{tenant}` → dashboard with status banner and `SetupChecklist` (dismiss/restore, `settings.manage`);
  `/account/restaurants` and the header switcher (POST, membership-checked).

## UI evidence (docs/phases/02/screenshots)
register-desktop, register-mobile-sw-validation, register-signed-in, register-verify-notice,
tenant-dashboard-pending, tenant-dashboard-active, tenant-switcher, tenant-suspended, account-restaurants,
platform-tenants-index, platform-tenant-show-pending, platform-tenant-show-active, platform-tenant-create.
Walkthrough performed in Chromium (Playwright) against `php artisan serve` with MariaDB: registration → verify notice →
pending dashboard → platform approve → active dashboard → Livewire dismiss over the real `/livewire/update` endpoint →
second restaurant + switcher → suspension 403 → Swahili mobile validation. A platform Owner opening a restaurant
workspace gets 404.

## SRS deviations / additions (for review)
1. Middleware order `resolve → membership → active` (SRS lists active before membership) so non-members cannot learn
   a restaurant's status (ADR-0011).
2. Added columns: `tenants.approved_at`, `tenants.archived_at`, `branches.is_primary`, `roles.description`,
   `activity_logs.ip_address`, `activity_logs.request_id`; generated columns `roles.tenant_key`,
   `branches.primary_tenant_id`; `(tenant_id, id)` unique keys for composite FKs.
3. `menus` created early (minimum columns) so onboarding can create the draft menu; menu content is Phase 06.
4. Platform roles are stored in `roles` (`scope=platform`) + `platform_user_roles` rather than a separate table set.
