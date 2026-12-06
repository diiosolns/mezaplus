# Phase 01: Application foundation (Laravel 13, Tabler, Livewire, auth, EN/SW)

Implements MezaPlus Phase 01 per SRS v1.0 §§01–03, 09–13, 16. Base: `main` @ `87695c9`.

## Summary
- Laravel **13.45.0** (latest stable; ADR-0001), Livewire **4.4.11** (Alpine bundled once), Tabler **1.8.1**, Vite 8; lockfiles committed.
- Layouts: marketing, platform (sidebar), tenant/workspace, customer (mobile-first); light/dark/system theme persisted.
- Auth on Laravel primitives (ADR-0002): login/logout with lockout, enumeration-safe password reset, email verification,
  password confirmation, suspended-user sign-out; profile (details, password, language/theme).
- Marketing: home, features ("coming soon"), indicative TZS pricing, demo, FAQ, contact; inquiries stored and emailed
  after commit (ADR-0006).
- Platform owner (interim allow-list, ADR-0005) edits public contact details at `/platform/settings`
  (defaults +255 752 194 092, support@mezaplus.nizybit.pw) or via `mezaplus:platform:contact`.
- English/Swahili throughout (UI, validation, emails); UTC storage, Africa/Dar_es_Salaam display; TZS formatting.
- Custom 401/403/404/419/429/500/503 pages with safe, context-aware return links.
- Migrations: users, password_reset_tokens, sessions, cache, jobs, failed_jobs, platform_settings, contact_inquiries.
- Idempotent `ProductionSeeder`; no hard-coded passwords; `mezaplus:create-platform-admin` (interactive).
- CI: Pint, Composer validate/audit, npm audit, Vite build, PHPUnit on MySQL 8.0 (PHP 8.3) and MariaDB 10.11 (PHP 8.4). No secrets, no deploy.

## Evidence
- Local: `phpunit` **130 tests / 483 assertions OK** on MariaDB 10.11; Pint clean; audits clean; clean-room install
  (migrate + seed ×3) OK; rollback/re-migrate OK. Details: `docs/phases/01/test-report.md`.
- Screenshots: `docs/phases/01/screenshots/`.

## Not included
Tenancy, onboarding/registration, roles catalogue, billing, menus, QR, campaigns, customers, loyalty, analytics,
scheduled jobs, API, deployment.

## Owner decisions requested
ADR-0005 (interim allow-list), ADR-0006 (inquiries table), ADR-0009 (commit SRS to public repo?), hosting PHP/DB versions.

## Docs
README, CHANGELOG, `docs/architecture.md`, `docs/database/schema.md`, `docs/routes.md`, `docs/permissions.md`,
`docs/configuration.md`, `docs/deployment.md`, `docs/requirements-traceability.md`, `docs/decisions/`,
`docs/guides/admin-guide.md`, `docs/PROJECT_STATUS.md`, `docs/phases/01/*`.

🤖 Generated with [Claude Code](https://claude.com/claude-code)

https://claude.ai/code/session_011mrd7brQZL2ovXrDYbacDT
