# Phase 03 plan: Employees, roles and branch access

- **SRS:** §02 (middleware, tenant context), §03 (employee management), §07.2–07.3 (identity, branches), §08
  (roles, permission matrix), §09 (routes), §10 (services), §12 (security).
- **Base:** `main` @ `ea5a236c413b5d90b49e7e30020d57a793672ef9` (Phase 02 merged, PR #2).
- **Branch:** `phase/03-access`.
- **Decisions:** owner approved all 11 recommendations on 2026-12-07. They are recorded in
  [ADR-0013](../../decisions/ADR-0013-access-model-and-invitations.md).

## Scope
1. **Schema (additive):**
   - `membership_branches`, `employee_profiles`, `employee_invitations`.
   - `tenant_memberships`: `public_id`, `branch_scope`, `deactivated_at/by`.
   - `roles.public_id`.
   - Composite tenant foreign keys.
2. **Access core:**
   - `TenantAccessService` becomes branch-aware.
   - `AccessAuthority` holds the no-escalation rules.
   - New `EnsurePermission` (`tenant.permission:`) and `EnsureBranchAccess` (`tenant.branch`) middleware.
   - Policies for memberships, roles, branches, invitations and users.
   - Permission-aware navigation.
3. **Services:**
   - `EmployeeService`: invite, resend, revoke, accept, register-and-accept, add, update, deactivate, reactivate,
     transfer ownership.
   - `RoleService`, `BranchService`, `PlatformUserService`.
4. **Catalogue:** platform roles Owner, Administrator and Support; nine restaurant roles following the SRS matrix.
   New codes `platform.users.view`, `platform.users.manage`, `platform.roles.manage`. `subscription.manage` is
   owner-only.
5. **UI (EN/SW):**
   - Tenant Employees: list, invitations, add or invite, employee page with ownership transfer.
   - Roles: list, view, create, clone, edit.
   - Branches: list, create, edit.
   - Invitation accept and register pages.
   - Platform Users: list and detail.
6. **Audit:** every access change is logged. Deactivation revokes access on the member's next request.
7. **Tests:**
   - All default role capabilities;
   - unauthorized branch access;
   - invitation replay, expiry, revocation and recipient binding;
   - suspended employee;
   - role escalation;
   - last owner;
   - cross-tenant role and branch assignment;
   - direct HTTP and Livewire bypass attempts;
   - concurrency.
8. **Docs:** ADR-0013, the reference docs, the admin guide and the phase records.

## Out of scope
- Plans, billing, feature flags and plan limits (Phase 04; prerequisites are in handover.md).
- Branch hours, tables and profile (Phase 05).
- Phone-only staff accounts.
- Owner MFA (Phase 12).
- An audit-log viewer.

## Risks
- **Privilege escalation through any entry point.** Mitigation: rules live in the services and the policies, and
  tests cover HTTP and Livewire.
- **Token leakage.** Mitigation: only the hash is stored, the token is sent only by email, the notification is
  encrypted, and the page sends no-referrer and no-store headers.
- **Races on ownership and invitations.** Mitigation: row locks, tested with a second connection.
- **Upgrading existing data.** Mitigation: the backfill gives existing memberships `all` branches, and the upgrade
  path was tested.
