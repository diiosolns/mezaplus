# ADR-0010: Platform roles replace the email allow-list

**Status:** Accepted (owner approved Phase 02 decision 5, 2026-12-06). Supersedes [ADR-0005](ADR-0005-interim-platform-owner-allow-list.md).

## Context
SRS §02 requires separate platform permissions ("administrators do not automatically inherit restaurant
privileges") and §07.2/§08 define `roles`, `permissions`, `role_permissions` and `platform_user_roles` with the
default platform roles Owner, Administrator and Support. Phase 01 used an `.env` email allow-list (ADR-0005).
Phase 02 creates the role tables anyway (restaurant Owner role for onboarding), so platform roles can move there now.

## Decision
- `permissions` holds every `module.action` code with a `scope` (`platform` or `tenant`). Platform codes are prefixed
  `platform.`; the two sets never overlap (`PermissionCatalog`, unit-tested).
- `roles.tenant_id` is NULL for platform roles and shared system restaurant roles. A stored generated column
  `tenant_key = COALESCE(tenant_id, 0)` makes `(scope, tenant_key, code)` unique even for NULL tenants.
- Platform access = active **and** email-verified user **and** a platform role (via `platform_user_roles`) holding
  the platform permission. `PlatformAccessService::can()` fails closed for unknown codes, tenant codes, inactive or
  unverified users.
- One `Gate::before` hook routes catalogue codes to the matching service by scope; a platform role can never satisfy
  a tenant ability and a restaurant membership can never satisfy a platform ability.
- Roles: Owner (all platform permissions), Administrator (tenants + audit view, no platform settings), Support
  (platform access, view tenants, view audit).
- Management: `mezaplus:create-platform-admin --role=…`, `mezaplus:platform:role grant|revoke <email> <role>`.
  Grants/revocations are audited. `MEZAPLUS_PLATFORM_OWNER_EMAILS` is **no longer an access check**; it is read only
  by the one-off upgrade command `mezaplus:platform:bootstrap-owners`.

## Consequences
- Existing Phase 01 installations must run `db:seed --class=ProductionSeeder` and
  `mezaplus:platform:bootstrap-owners` once after migrating (see deployment guide); otherwise nobody has platform
  access (fail closed).
- A platform-users screen is still to come (platform operations); until then roles are managed by command.
