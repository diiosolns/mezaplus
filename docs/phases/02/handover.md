# Phase 02 handover

- **Base:** `main` @ `7c41166ccee5b3d1a380cc37413b3b69a5d88577`
- **Branch:** `phase/02-tenancy` (head SHA reported at Gate A / in the PR)
- **Status:** ready for review — not merged.

## Completed
Shared-database tenancy with fail-closed scoping, tenant middleware, tenant-aware Livewire/jobs/cache, platform roles
and permission catalogue, atomic self-service and platform-created onboarding, restaurant lifecycle
(approve/activate/suspend/archive) with row locking and audit, workspace dashboard and setup checklist, restaurant
switching, activity log foundation. See implementation.md.

## Dependencies introduced
None (no new Composer or npm packages).

## Upgrade notes (existing Phase 01 installations)
Run migrations and `ProductionSeeder`, then `php artisan mezaplus:platform:bootstrap-owners` **before** relying on
`/platform`: the env allow-list no longer grants access (docs/deployment.md).

## Known issues / follow-ups
1. Remote branch `phase/01-foundation` (merged) still exists: deletion was approved but the session's GitHub proxy
   refused it (HTTP 403). Delete it in the GitHub UI (Branches → delete).
2. No UI for platform roles yet (CLI only); no activity-log viewer yet (`platform.audit.view` reserved) — Phase 11/12.
3. Slugs cannot be changed after registration (a rename flow with redirects can come with Phase 07 public URLs).
4. Email verification for platform-created new owners happens via the set-password link (reset email); a dedicated
   invitation email arrives with Phase 03 invitations.
5. Pending-restaurant notification is mailed to the public support address (platform settings); no in-app inbox yet.
6. Inherited from Phase 01: no Content-Security-Policy yet; CSS bundle ~147 kB gzip; trusted proxies to configure.

## Phase 03 (Employees, roles and branch access) prerequisites — not implemented
- **Merge:** Phase 02 merged to `main`; CI green on MySQL 8.0 and MariaDB 10.11.
- **Tables (additive):**
  - `employee_profiles` (`tenant_id`, `membership_id`, job title, phone, status) — composite FK
    `(tenant_id, membership_id) → tenant_memberships (tenant_id, id)`.
  - `employee_invitations` (`tenant_id`, email, token hash, role ids, branch ids, expires_at, accepted_at, invited_by).
  - `membership_branches` (`tenant_id`, `membership_id`, `branch_id`) — composite FKs to
    `tenant_memberships (tenant_id, id)` and `branches (tenant_id, id)`; unique (membership_id, branch_id).
  - Custom restaurant roles: rows in `roles` with `tenant_id` set and `scope=tenant`, `is_system=false`; the unique
    key `(scope, tenant_key, code)` already supports them. `role_permissions` must only link tenant-scope permissions
    (enforce in the service).
- **Middleware:** `EnsureBranchAccess` (branch route parameter must be in the membership's branches, owners/managers
  all branches) and `EnsurePermission` (alias for `can:` with tenant semantics), after `tenant.active` in the
  `/app/{tenant}` group.
- **Use:** `BelongsToTenant` on every new model; `TenantAccessService::can()` (extend to branch-aware checks);
  `AuditService::record()` for invitations, role and branch changes; `Livewire\Concerns\TenantAware` for new
  components; `Jobs\Concerns\TenantAware` for invitation mail jobs.
- **Rules to keep:** the owner membership cannot be removed or demoted below one active owner (mirror the platform
  last-owner guard with a row lock); employees never receive platform roles; invitations accept only for the
  invited email and verified accounts.
- **UI:** employees list/invite/edit, roles editor (custom roles from the catalogue), branch assignment; a platform
  **users** screen (search users, suspend, platform roles) using `platform.users.*` permissions to be added to the
  catalogue.
- **Tests:** cross-tenant invitation acceptance, branch access isolation, role editing limited to own tenant,
  last-owner race with a second connection.
