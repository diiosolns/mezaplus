# ADR-0013: Restaurant access model, invitations and ownership

- **Status:** Accepted (owner approved all 11 Phase 03 decisions, 2026-12-07)
- **Phase:** 03 — Employees, roles and branch access
- **SRS:** §02, §03, §07.2–07.3, §08–§10, §12

## Context
The SRS defines employees, roles and branch access but leaves open several points: how many owners a restaurant has,
how branch access is expressed, what limits stop a manager from escalating privileges, how invitations work for
people who already have an account at another restaurant, and how the platform manages user accounts.

## Decision
1. **Exactly one owner** (`tenant_memberships.is_owner`). The owner holds every restaurant permission. Ownership
   moves only through **transfer**: the owner confirms their password and types the restaurant slug. The tenant
   row is locked, the old owner becomes a **Manager**, and the change is audited. Afterwards the service asserts
   that exactly one owner remains. The owner membership can never be deactivated, demoted or edited, by anyone.
2. **Default roles** stay as in Phase 02 (`PermissionCatalog::tenantRoles()`). **Owner-only** permissions
   (`PermissionCatalog::OWNER_ONLY` = `subscription.manage`) are never placed in any other role, system or custom.
3. **Branch scope** is stored as `tenant_memberships.branch_scope`, either `all` or `selected`:
   - `all` includes future branches.
   - `selected` uses `membership_branches`. With no branches selected, the member has no branch access.
   - Owners are always `all`.
   - New employees default to `selected` in the form.
   - Existing memberships were backfilled to `all`, so their behaviour is unchanged.
4. **No privilege escalation** (`AccessAuthority`):
   - An actor may only assign roles whose permissions are a subset of their own, and only branches inside their own
     scope. Assigning `all` requires the actor to have `all`.
   - An actor may only manage a member whose permissions and branches are a subset of the actor's. Nobody manages
     the owner, and nobody manages themselves.
   - Custom roles may only be built from permissions the actor holds.
   - Only all-branch members may create or delete branches or change the primary branch.
   - These rules are enforced in the services and in the policies, so every controller and Livewire action applies
     them.
5. **Invitations**:
   - An email address is required. A phone number is stored but not used yet.
   - The token is 32 random bytes, sent only by email. The database stores only its SHA-256 hash (`token_hash`).
   - Tokens expire after `TENANCY_INVITATION_TTL_DAYS` days (default 7) and are single-use: acceptance locks the
     invitation row.
   - The accepting account's email must match the invitation. A new person registers with that email fixed, and the
     email is marked verified because the token proves the mailbox. An existing user of another restaurant signs in
     and accepts.
   - Re-sending replaces the token. There is a 60 s cool-down and a limit of 5 sends.
   - Invitations can be revoked.
   - At acceptance, the inviter's **current** membership and authority are checked again. If the inviter was demoted
     or deactivated, the invitation no longer works.
   - A generated `pending_email` column limits each email to one open invitation per restaurant.
   - The invitation email is a queued, encrypted notification sent after commit. The invitation page sends
     `Referrer-Policy: no-referrer` and `Cache-Control: no-store`.
6. **Direct add** (no invitation step):
   - An existing account joins the restaurant immediately and is notified.
   - A new email gets a new account and a set-password link. Completing the password reset marks the email verified.
   - Phone-only staff accounts are deferred.
7. **Deactivation**:
   - It sets the membership to `inactive` and records `deactivated_at` and `deactivated_by`.
   - Access is revoked on the member's next HTTP or Livewire request: the membership middleware and the Livewire
     `TenantAware` hydrate both answer with 404 or 403.
   - Reactivation or a new invitation restores the membership.
   - **Account suspension** is a separate, platform-level switch that applies everywhere.
8. **Basic branch management** in this phase: name, slug, address, phone, status and the primary branch. Only a
   non-primary branch with no staff assigned can be deleted. A primary branch cannot be deactivated. Phase 05 adds
   opening hours, tables and the branch profile.
9. **Custom roles**:
   - Restaurants can create, edit and delete them. Their codes look like `custom_<slug>`.
   - System roles are read-only but can be cloned.
   - A role assigned to anyone cannot be deleted.
   - `roles.public_id` (a ULID) is used in URLs and forms.
10. **Platform users screen**:
    - Support can view.
    - Owner and Administrator can suspend or reactivate accounts, but never their own and never a platform Owner's.
    - Only a platform Owner can grant or revoke platform roles. The last platform Owner cannot be removed.
    - New permission codes: `platform.users.view`, `platform.users.manage`, `platform.roles.manage`.
11. **Owner MFA** is deferred to Phase 12 (security hardening).

## Deviations from the SRS
- **Added columns:**
  - `tenant_memberships`: `public_id`, `branch_scope`, `deactivated_at`, `deactivated_by`;
  - `roles.public_id`;
  - `employee_profiles.phone`;
  - `employee_invitations`: `public_id`, `name`, `job_title`, `branch_scope`, JSON `role_ids` and `branch_ids`,
    `last_sent_at`, `send_count`, `accepted_by`, `membership_id`, `revoked_at`, `revoked_by`, and the generated
    `pending_email`.
- **Single-owner model.** The SRS mentions "owner" without a count.
- **Middleware aliases:** `EnsurePermission` is registered as `tenant.permission:<code>[,<code>…]` and
  `EnsureBranchAccess` as `tenant.branch[:param]`.
- **Password reset marks the email verified.** Receiving the reset link proves ownership of the address.

## Consequences
- Every new module route uses `tenant.permission:` and, for branch-scoped records, `tenant.branch`. Its policy checks
  the record with `TenantAccessService::can(user, code, branch: $branch)`.
- New restaurant permissions must be added to `PermissionCatalog` and seeded. Decide for each one whether it is
  owner-only.
- After deploying, the seeder must be re-run to add the three new platform permissions.
