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
* empty until Phases 02 and 07
```

## Layer conventions (binding for all phases)

| Layer | Location | Rule |
|---|---|---|
| Controllers | `app/Http/Controllers/{Marketing,Auth,Account,Platform,Preferences}` (later `Tenant`, `Customer`, `Api/V1`) | Validate (FormRequest or `validate`), authorize, call one service, return a response. No business logic. |
| Livewire | `app/Livewire/{Marketing,Account,Platform}` (later `Tenant`, `Customer`), views in `resources/views/livewire` | Class-based components. **Authorize in `mount()` and in every action.** Delegate to services. `#[Locked]` for properties that must not be changed by the client. |
| Services | `app/Services/{Access,Platform}` (later `Tenancy`, `Billing`, `Menu`, `QRCode`, …) | Public typed methods, explicit return types, own the DB transaction boundary. |
| DTOs | `app/DTOs/{Access,Platform}` | `final readonly` classes; created from validated input only. |
| Domain exceptions | `app/Exceptions/Domain` | Thrown by services; translated to HTTP/validation responses by callers. |
| Events | `app/Events/<Module>` | Implement `ShouldDispatchAfterCommit` when fired inside a transaction. |
| Listeners | `app/Listeners/<Module>` | Auto-discovered. Side effects (mail, notifications) are `ShouldQueue` (database queue). |
| Authorization | Gates in `AppServiceProvider` now; Policies in `app/Policies` from Phase 03 | Ability names use `module.action` (SRS §08), e.g. `platform.settings.manage`. |
| Support | `app/Support` | Small framework-agnostic helpers: `Money`, `DisplayTime`, `Locales`, `ThemeResolver`, `ErrorContext`, `PlatformAccess`, `Navigation\NavigationBuilder`. Phase 02 adds `TenantContext`. |
| Config | `config/mezaplus.php`, `config/restaurant.php`, `config/marketing.php`, `config/navigation.php` | Read config, never `env()`, outside config files. |

## Request pipeline (Phase 01)

Global: `TrackRequestContext` (request id → logs, queued jobs, `X-Request-Id`) → … → `SecurityHeaders`.
Web group adds: sessions, CSRF (`PreventRequestForgery` in Laravel 13), `SetLocale`.
Route middleware aliases: `active` (`EnsureUserIsActive`), `platform` (`EnsurePlatformUser`).
Unmatched URLs go through `Route::fallback` so 404 pages have session, locale and theme.

SRS §02 middleware still to come: `ResolveTenant`, `EnsureTenantActive`, `EnsureTenantMembership` (Phase 02),
`EnsureBranchAccess`, `EnsurePermission` (Phase 03), `EnsureSubscriptionActive`, `EnsureFeatureEnabled` (Phase 04),
`ResolveCustomerSession` (Phases 07/09).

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
commit**. From Phase 02, every tenant cache key must include the tenant id (`tenant:{id}:…`).
