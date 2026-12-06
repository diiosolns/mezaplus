# ADR-0001: Laravel 13 and pinned stack versions

**Status:** Accepted — owner instruction "use the latest stable Laravel version" (2026-12-06).

## Context
SRS §13 states "Laravel 12 or supported compatible version; PHP 8.3/8.4". The engineering contract requires the
latest stable Laravel at initialization, verified from official sources, with no silent upgrades/downgrades later.

## Evidence (2026-12-06)
- Composer/Packagist: latest stable `laravel/framework` **v13.45.0**; skeleton `laravel/laravel` v13.11.0.
- Official release notes (laravel/docs `13.x/releases.md`; laravel.com is not reachable from the build
  environment): Laravel 13 released **17 March 2026**, PHP **8.3–8.5**, bug fixes until **Q3 2027**, security fixes
  until **17 March 2028**. Laravel 12 receives security fixes only (bug fixes ended 13 Aug 2026).
- Livewire **v4.4.11** requires `illuminate/* ^10|^11|^12|^13` — compatible.
- @tabler/core **1.8.1** (Bootstrap 5.3) — framework-agnostic CSS/JS, compatible.
- Build/test environment: PHP 8.3.6, MariaDB 10.11.14, Node 22.

## Decision
Use Laravel 13.x (13.45.0 locked), PHP ≥ 8.3, Livewire 4.4.11, Tabler 1.8.1, Tabler Icons 3.55.0, Vite 8.4.1.
`composer.lock` and `package-lock.json` are committed. Upgrades (including minor framework bumps beyond the lock)
are proposed separately, never bundled silently into feature phases.

## Consequences
- Hosting must offer PHP 8.3+ (cPanel MultiPHP). PHP 8.2-only hosts cannot run the application.
- Laravel 13 renames CSRF middleware to `PreventRequestForgery` (origin-aware); no custom CSRF code is used.
- Laravel's skeleton dev dependency `laravel/pao` (agent-friendly test output) is kept; set `PAO_DISABLE=1` for
  standard PHPUnit output.
