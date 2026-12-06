# Phase 01 handover

- **Base:** `main` @ `87695c9ff889186b6b4a4a3266bab798b93e1cdd`
- **Branch:** `phase/01-foundation` (head SHA reported at Gate A / in the PR)
- **Status:** ready for review — not merged.

## Completed
Laravel 13 foundation, four layouts, auth suite, profile, EN/SW, theme, error pages, marketing site with stored
inquiries, platform contact settings, migrations/seeders, CI, documentation (see implementation.md).

## Dependencies introduced
`laravel/framework` 13.45.0, `livewire/livewire` 4.4.11, `@tabler/core` 1.8.1, `@tabler/icons-webfont` 3.55.0,
`vite` 8.4.1, `laravel-vite-plugin` 3.2.1 (plus Laravel skeleton defaults). Tailwind removed.

## Known issues / follow-ups
1. ADR-0005 allow-list must be replaced by platform roles (Phase 03); migrate allow-listed emails to Owner role.
2. ADR-0006 inquiries have no admin inbox UI yet; retention policy pending.
3. ADR-0009 SRS PDF not committed (public repo) — owner decision.
4. CSS bundle ~147 kB gzip (icon font); slim customer bundle before Phase 07.
5. No Content-Security-Policy yet (Livewire/Alpine need careful nonce setup) — Phase 12 hardening.
6. Trusted proxy configuration needed if deployed behind Cloudflare/load balancer.
7. Registration CTA points to Contact until Phase 02 onboarding exists.

## Phase 02 (Multi-tenancy and onboarding) prerequisites
- Phase 01 PR merged to `main`; CI green on MySQL 8.0 and MariaDB 10.11.
- Decisions for Phase 02: tenant slug rules/reserved words (e.g. `platform`, `account`, `login`, `app`, `r`, `q`);
  whether self-service registration is open or requires platform approval (SRS §03 "approve"); trial length
  (plans arrive in Phase 04 — onboarding may record "trial selected" only); default branch/menu naming in EN/SW.
- Build on: `users` (owner identity), `PlatformSettingsService`, `config/restaurant.php` defaults, empty
  `routes/tenant.php` (`/app/{tenant}`, names `tenant.*`), `layouts/tenant.blade.php`, `NavigationBuilder`,
  `ErrorContext` (`/app/*` → dashboard link), `UserProvisioningService`.
- To implement: `tenants`, `tenant_settings`, `tenant_memberships` (+ minimal `branches` for primary branch if agreed),
  `TenantContext`, `TenantResolver`, `ResolveTenant`/`EnsureTenantActive`/`EnsureTenantMembership` middleware,
  tenant-scoped binding, `TenantRegistrationService` (single transaction), `TenantRegistered` event after commit,
  cross-tenant isolation tests on MySQL.

## Migration / rollback
- Forward: `php artisan migrate --force` then `php artisan db:seed --class=ProductionSeeder --force` (idempotent).
- Rollback (non-production only): `php artisan migrate:rollback --step=5` (verified on a throwaway DB). Production:
  restore the pre-deployment backup instead.

## Local verification
```bash
git switch phase/01-foundation
composer install && npm ci && npm run build
cp .env.example .env && php artisan key:generate   # set DB_* first
php artisan migrate && php artisan db:seed
php artisan mezaplus:create-platform-admin          # then set MEZAPLUS_PLATFORM_OWNER_EMAILS
php artisan serve                                   # http://localhost:8000
DB_USERNAME=… DB_PASSWORD=… php artisan test        # needs database mezaplus_testing
vendor/bin/pint --test
```
