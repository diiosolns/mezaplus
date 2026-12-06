# Architecture

SRS references: §02 (architecture and tenant isolation), §09.4 (directories), §10 (services/events/Livewire).

## Style

A **modular monolith** on one shared MySQL/MariaDB database, deployable to cPanel without Redis or a
persistent Node process. Tenancy (Phase 02) uses a shared database with a mandatory `tenant_id` and
path-based URLs (`/app/{tenant}`, `/r/{tenant}`).

```
Browser ─► routes (web, auth, platform, tenant*, customer*) ─► middleware ─► thin controllers / Livewire
                                                                            │
                                                     Form requests / validation, Gates & Policies
                                                                            │
                                                     Services (typed DTOs, transactions, domain exceptions)
                                                                            │
                                                     Eloquent models ─► MySQL InnoDB   Events (after commit) ─► queued listeners
* customer routes empty until Phase 07
```

## Layer conventions (binding for all phases)

| Layer | Location | Rule |
|---|---|---|
| Controllers | `app/Http/Controllers/{Marketing,Auth,Account,Onboarding,Platform,Preferences,Tenant}` (later `Customer`, `Api/V1`) | Validate (FormRequest or `validate`), authorize, call one service, return a response. No business logic. |
| Livewire | `app/Livewire/{Marketing,Account,Platform,Tenant}` (later `Customer`), views in `resources/views/livewire` | Class-based components. **Authorize in `mount()` and in every action.** Delegate to services. `#[Locked]` for properties that must not be changed by the client. |
| Services | `app/Services/{Access,Audit,Platform,Tenancy}` (later `Billing`, `Menu`, `QRCode`, …) | Public typed methods, explicit return types, own the DB transaction boundary. |
| DTOs | `app/DTOs/{Access,Platform,Tenancy}` | `final readonly` classes; created from validated input only. |
| Domain exceptions | `app/Exceptions/Domain`, `app/Exceptions/Tenancy` | Thrown by services; translated to HTTP/validation responses by callers. |
| Events | `app/Events/<Module>` | Implement `ShouldDispatchAfterCommit` when fired inside a transaction. |
| Listeners | `app/Listeners/<Module>` | Auto-discovered. Side effects (mail, notifications) are `ShouldQueue` (database queue). |
| Authorization | One `Gate::before` routes catalogue codes to `PlatformAccessService` / `TenantAccessService` (docs/permissions.md); Policies in `app/Policies` from Phase 03 | Ability names use `module.action` (SRS §08), e.g. `platform.settings.manage`. |
| Support | `app/Support` | Small framework-agnostic helpers: `Money`, `DisplayTime`, `Locales`, `ThemeResolver`, `ErrorContext`, `TenantContext`, `Access\PermissionCatalog`, `Tenancy\{TenantSlug,TenantCache}`, `Navigation\NavigationBuilder`. |
| Config | `config/mezaplus.php`, `config/restaurant.php`, `config/marketing.php`, `config/navigation.php` | Read config, never `env()`, outside config files. |

## Request pipeline

Global: `TrackRequestContext` (request id → logs, queued jobs, `X-Request-Id`; **clears `TenantContext`**) → … →
`SecurityHeaders`. Web group adds: sessions, CSRF (`PreventRequestForgery` in Laravel 13), `SetLocale`.
Route middleware aliases: `active` (`EnsureUserIsActive`), `platform` (`EnsurePlatformUser`, platform roles —
ADR-0010), `tenant.resolve`, `tenant.membership`, `tenant.active[:setup]`.
Unmatched URLs go through `Route::fallback` so 404 pages have session, locale and theme.

Tenant workspace (`/app/{tenant}`), in this order:

```
auth → verified → active → tenant.resolve → tenant.membership → tenant.active[:setup] → SubstituteBindings → can:<permission>
```

- `ResolveTenant` looks the slug up (unscoped), sets `TenantContext` and is placed **before** `SubstituteBindings`
  in the priority list, so every route-model binding of a tenant-owned model is already scoped.
- `EnsureTenantMembership` requires an active membership of the signed-in user (404 otherwise — the restaurant's
  existence and status are not revealed). Platform roles grant nothing here (no privilege inheritance).
- `EnsureTenantActive` allows `active`; with `:setup` also lets **owners** into a `pending` restaurant. Suspended and
  archived restaurants get the 403 `tenant.unavailable` page.
- The SRS lists `ResolveTenant → EnsureTenantActive → EnsureTenantMembership`; membership is checked before status so
  non-members cannot probe status (ADR-0011).
- These three are also Livewire persistent middleware, so `/livewire/update` re-applies them.

Still to come: `EnsureBranchAccess`, `EnsurePermission` (Phase 03), `EnsureSubscriptionActive`,
`EnsureFeatureEnabled` (Phase 04), `ResolveCustomerSession` (Phases 07/09).

## Tenancy (Phase 02, ADR-0011)

- `TenantContext` (scoped singleton) holds the current tenant and membership. It is set only by `ResolveTenant`,
  `TenantContext::run()` and the job middleware, and is cleared at the start of each request and around every
  queued job (long-lived workers never leak a tenant).
- Tenant-owned models use `BelongsToTenant`: a global `TenantScope` that **matches nothing without a context**
  (fail closed), fills `tenant_id` on create, refuses a create/update for another tenant (`TenantMismatch`) or
  without context (`MissingTenantContext`), and makes `tenant_id` immutable. Cross-tenant reads must be explicit:
  `Model::acrossTenants()` (platform screens, the onboarding service).
- Database guards: composite FK `membership_roles (tenant_id, membership_id) → tenant_memberships (tenant_id, id)`,
  `(tenant_id, id)` unique keys on branches/menus/memberships for Phase 03+ composite FKs, one primary branch per tenant.
- Livewire: components use `App\Livewire\Concerns\TenantAware` — a `#[Locked]` tenant public id captured on mount
  and re-checked on every hydrate (tenant, active membership, status) plus persistent middleware.
- Jobs: `App\Jobs\Concerns\TenantAware` captures the tenant id at dispatch; the `WithTenantContext` job middleware
  runs the job inside `TenantContext::run()` and deletes it if the tenant no longer exists.
- Cache: `TenantCache::key($tenantId, …)` → `tenant:{id}:…`. Exports (Phase 11) must take an explicit tenant id.
- Onboarding: `TenantRegistrationService` creates tenant, settings, owner membership, primary branch and draft menu in
  **one transaction**; `TenantRegistered` is dispatched after commit (ADR-0012). Status changes go through
  `TenantStatusService` under `lockForUpdate`.
- Audit: `AuditService` writes append-only `activity_logs` rows (actor, tenant, subject, request id, IP).

## Front end

- `resources/js/app.js` imports Tabler's bundled Bootstrap JS and registers the Alpine `themeSwitcher` component on
  `alpine:init`. **Alpine is provided by Livewire's `@livewireScripts`** and must never be imported or started
  separately (prevents double initialisation; verified in-browser: `window.Alpine` present, one Livewire script).
- Theme: server renders `data-bs-theme` from user preference → cookie → `auto`; a tiny inline script resolves
  `auto` with `prefers-color-scheme` before CSS paints (no flash).
- Layouts live in `resources/views/layouts/{marketing,platform,tenant,customer}.blade.php`; error pages use a
  standalone `errors/layout.blade.php` that needs no database or session.

## Time, money, language

- Storage: UTC (`app.timezone = UTC`; MySQL session `time_zone = +00:00`). Display: `DisplayTime` converts to
  `mezaplus.display_timezone` (Africa/Dar_es_Salaam).
- Money: `DECIMAL(18,2)` stored, handled as strings, formatted by `Money::format()` (no floats). Default currency TZS.
- Language: English and Swahili; JSON strings in `lang/sw.json`, groups in `lang/{en,sw}/*.php`. A unit test fails if
  any `__('…')` string lacks a Swahili translation.

## Caching

`PlatformSettingsService` caches the platform settings map under `platform:settings:v1` and invalidates **after
commit**. Every tenant cache key includes the tenant id (`TenantCache`, `tenant:{id}:…`); permission codes are memoised
per request in `TenantContext`, not in the shared cache.
