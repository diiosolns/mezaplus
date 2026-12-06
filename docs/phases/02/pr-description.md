# Phase 02: Multi-tenancy and onboarding

Implements MezaPlus Phase 02 per SRS v1.0 §§02–03, 07.1–07.3, 09–10, 12. Base: `main` @ `7c41166`.

## Summary
- Shared-database tenancy (ADR-0011): `TenantContext`, fail-closed `BelongsToTenant` scope, `ResolveTenant` →
  `EnsureTenantMembership` → `EnsureTenantActive` on `/app/{tenant}` (before route-model binding), tenant-aware
  Livewire (locked tenant + persistent middleware), queued jobs (`TenantAware` + `WithTenantContext`) and cache keys;
  context cleared per request and per job.
- 9 additive migrations: tenants, tenant_settings, permissions/roles/role_permissions, platform_user_roles,
  tenant_memberships, membership_roles (composite FK), branches, menus (draft prerequisite), activity_logs.
- Platform roles Owner/Administrator/Support replace the env allow-list (ADR-0010, supersedes ADR-0005); permission
  catalogue (6 platform + 47 restaurant codes) and 9 system restaurant roles seeded idempotently. No inheritance
  between platform and restaurant permissions.
- Self-service registration at `/register` (rate limit, honeypot, reserved slugs) and platform-created restaurants;
  one transaction creates restaurant, settings, owner membership, Main Branch and draft Main Menu (EN/SW names);
  `TenantRegistered` after commit; trial recorded as plan intent (ADR-0012).
- Lifecycle: pending → active → suspended ↔ active → archived (final), row-locked and audited; platform
  Restaurants list (Livewire search/filter/pagination), details and actions.
- Workspace dashboard with setup checklist, "My restaurants" and restaurant switcher.
- Commands: `mezaplus:platform:role`, `mezaplus:platform:bootstrap-owners`, `create-platform-admin --role`.

## Evidence
- `phpunit`: **OK (255 tests, 1427 assertions)** on MariaDB 10.11; random order ×3 OK.
- Pint clean; `composer validate --strict` OK; Composer/npm audits clean; `npm run build` OK.
- Clean DB: migrate, ProductionSeeder ×2 (idempotent), full rollback and re-migrate OK.
- Screenshots: `docs/phases/02/screenshots/` (13). Full report: `docs/phases/02/test-report.md`.

## Upgrade note
After deploying, run `php artisan db:seed --class=ProductionSeeder --force` and
`php artisan mezaplus:platform:bootstrap-owners`; the env allow-list alone no longer opens `/platform`.

## SRS deviations for review
1. Middleware order resolve → membership → active (SRS: active before membership) to avoid leaking status.
2. Added columns: `tenants.approved_at/archived_at`, `branches.is_primary`, `roles.description`,
   `activity_logs.ip_address/request_id`; generated `roles.tenant_key`, `branches.primary_tenant_id`.
3. Minimal `menus` table created now for the onboarding draft menu.

## Not included
Employees, invitations, branch access, custom roles (Phase 03 — prerequisites in handover.md); plans/billing (04).
No deployment, no live messages or charges.

🤖 Generated with [Claude Code](https://claude.com/claude-code)

https://claude.ai/code/session_011mrd7brQZL2ovXrDYbacDT
