# Phase 02 test report

## Environment
- Ubuntu 24.04 container, PHP 8.3.6, Composer 2.8.12, Node 22 / npm 10
- MariaDB 10.11.14 (local): `mezaplus_testing` (tests), throwaway `mezaplus_fresh` (clean install, dropped afterwards)
- Chromium + Playwright for UI checks. Date: 2026-12-06

## Commands and results
| # | Command | Exit | Result |
|---|---|---|---|
| 1 | `PAO_DISABLE=1 php vendor/bin/phpunit` (DB_HOST=127.0.0.1, MariaDB) | 0 | **OK (255 tests, 1427 assertions)** |
| 2 | `php vendor/bin/phpunit --order-by=random` (3 runs, different seeds) | 0 | OK (255 tests, 1427 assertions) each run |
| 3 | `vendor/bin/pint --test` | 0 | clean |
| 4 | `composer validate --strict` | 0 | valid |
| 5 | `composer audit --abandoned=ignore` | 0 | no advisories |
| 6 | `npm audit --omit=dev --audit-level=high` | 0 | 0 vulnerabilities |
| 7 | `npm run build` | 0 | CSS 1,024.85 kB / 147.25 kB gzip; JS 206.38 kB / 61.48 kB gzip |
| 8 | Throwaway DB: `migrate --force`, `db:seed --class=ProductionSeeder --force` ×2 | 0 / 0 / 0 | 14 migrations; 53 permissions, 12 roles, 171 role-permission rows, 2 settings, 0 users (idempotent) |
| 9 | Throwaway DB: `migrate:rollback --force` then `migrate --force` | 0 / 0 | all tables dropped except `migrations`, then recreated |
| 10 | `php artisan route:cache`, `config:cache` (then cleared) | 0 | cacheable (no closures) |
| 11 | Playwright walkthrough (desktop 1366×860, iPhone 13, EN/SW) | 0 | screenshots in `screenshots/` |

Not run here: MySQL 8.0 and PHP 8.4 (CI matrix runs them after push); real SMTP (log/array mailers only).

## Coverage by test class (new or changed in Phase 02)
| Class | Focus | Pos | Neg | Authz | Isolation | Concurrency |
|---|---|---|---|---|---|---|
| `Tenancy/OnboardingTest` (11) | guest and signed-in registration, pending vs auto-active, Swahili defaults, invalid input creates nothing, taken slug/email, registration disabled, rate limit, draft menu/pending restaurant not public, verified owner prepares pending restaurant | ✔ | ✔ | ✔ | | |
| `Tenancy/OnboardingAtomicityTest` (6) | failure at any step rolls back everything incl. the new owner; missing catalogue fails closed; slug race loser gets `SlugUnavailable`; service-level slug rules; event only after outer commit; existing owner kept on failure | ✔ | ✔ | | | ✔ (slug race) |
| `Tenancy/TenantIsolationTest` (14) | scoped queries, fail closed without context, writes must match context, immutable `tenant_id`, relationships, composite FK, one primary branch, per-tenant slugs, child route binding, workspace pages, cache keys, settings cache, `run()` restore, fresh context per request | ✔ | ✔ | ✔ | ✔ | |
| `Tenancy/TenantLivewireTest` (9) | actions write only to own tenant, rehydration from locked id, other tenant's context refused, locked id tamper, non-member mount, suspension and membership loss mid-session, permission per action, persistent middleware | ✔ | ✔ | ✔ | ✔ | |
| `Tenancy/TenantJobContextTest` (5) | runs in dispatching tenant, refuses dispatch without tenant, no leak + restore, worker clears context before each job, deleted tenant | ✔ | ✔ | | ✔ | |
| `Tenancy/TenantAccessTest` (14) | guest/unverified, unknown slug, non-member 404 without status leak, no platform→restaurant or restaurant→platform inheritance, pending owner-only, suspended/archived blocked, inactive membership/user, missing permission, SRS role matrix, owner limited to own tenant, fail-closed checks, permitted navigation | ✔ | ✔ | ✔ | ✔ | |
| `Tenancy/MembershipSwitchingTest` (5) | list and switch, switcher shows own restaurants only, foreign membership refused, POST + CSRF only, no-restaurant CTA | ✔ | ✔ | ✔ | ✔ | |
| `Tenancy/TenantStatusConcurrencyTest` (3) | second MySQL connection holds `FOR UPDATE` → service waits (lock wait 1205); validation against the locked row, not a stale model; duplicate membership blocked by unique index | ✔ | ✔ | | | ✔ |
| `Platform/TenantManagementTest` (10) | list with owners, Livewire search/filter/paginate, non-platform forbidden, create for existing/new owner, validation, Support role read-only, show page, full lifecycle, invalid status values/methods | ✔ | ✔ | ✔ | | |
| `Platform/PlatformAccessTest` (rewritten) | roles, unverified/suspended, revocation, audit, no restaurant abilities | ✔ | ✔ | ✔ | ✔ | |
| `Console/PlatformRoleCommandsTest` (4) | grant/revoke, last-owner guard, bad input, bootstrap from legacy allow-list | ✔ | ✔ | ✔ | | |
| `Database/TenancySchemaTest` (6) | SRS fields, tenant-aware unique keys and composite FKs, short index names, NULL-safe system role uniqueness, idempotent catalogue seeding, append-only activity log | ✔ | ✔ | | ✔ | |
| `Unit/TenancyRulesTest` (3) | status transition table, slug rules, catalogue consistency | ✔ | ✔ | | | |

Updated Phase 01 tests: `CommandsTest`, `ContactSettingsTest`, `SecurityBoundaryTest` (platform roles instead of the allow-list).

## Issues found and fixed during the phase
Sync-queue listeners clearing the caller's context; Livewire forbidden response invalidating a reused snapshot in
tests; `Route::redirect` producing the wrong target; duplicate flash on the platform show page; untranslated terms
message; wrong permission-count expectation; random-order leaks from `DatabaseTruncation` (fixed with tearDown
truncation); revoking the last platform Owner was possible (guard added; 3 existing tests now create a second Owner first).

## Limitations
- CI (MySQL 8.0 / PHP 8.4) runs only after the branch is pushed (Gate A).
- Concurrency proven with a second connection for tenant status changes; the slug race and duplicate membership
  rely on unique indexes (tested). The last-owner guard uses `lockForUpdate` but has no two-connection test.
- No automated accessibility audit; screenshots reviewed manually.
