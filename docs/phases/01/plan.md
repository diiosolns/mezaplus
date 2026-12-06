# Phase 01 plan — Application foundation

- **Branch:** `phase/01-foundation` from `main` @ `87695c9` (approved bootstrap baseline).
- **SRS sections:** 01–03, 09–13, 16.
- **Owner approvals (2026-12-06):** repository `diiosolns/mezaplus` and `main` bootstrap; latest stable Laravel
  (13.x); custom auth on Laravel primitives; storing SRS (on hold, ADR-0009); interactive admin command without
  seeded passwords; indicative pricing; contact form; public contacts +255 752 194 092 /
  support@mezaplus.nizybit.pw **editable by the platform owner**.

## Scope delivered
1. Laravel 13.45.0 skeleton, Livewire 4.4.11, Tabler 1.8.1, Vite 8; lockfiles committed.
2. Layouts: marketing, platform, tenant (workspace), customer; responsive nav; theme persistence.
3. Auth: login/logout, throttling, reset, verification, password confirmation, profile, preferences.
4. Custom 401/403/404/419/429/500/503 pages with context-aware safe return links.
5. Marketing: home, features, pricing (indicative), demo, FAQ, contact (+ stored inquiries).
6. EN/SW, TZS, UTC storage / Africa/Dar_es_Salaam display.
7. Migrations: users, password reset, sessions, cache, jobs/failed_jobs, platform_settings, contact_inquiries.
8. Safe idempotent seeders; `.env.example`; CI on MySQL 8.0 + MariaDB 10.11.
9. Platform settings page for contact details (owner allow-list, ADR-0005).
10. Documentation contract files and ADRs.

## Out of scope (explicitly not implemented)
Tenancy, registration/onboarding, roles/permissions catalogue, billing, menus, QR, campaigns, customers, loyalty,
analytics, scheduled jobs, API, production deployment.

## Risks
- Host must provide PHP ≥ 8.3 (Laravel 13).
- Interim allow-list (ADR-0005) must be replaced in Phase 03.
- CSS bundle size (icon font) for future customer pages (ADR-0007).
