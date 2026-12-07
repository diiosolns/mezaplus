# Phase 03 implementation

See [ADR-0013](../../decisions/ADR-0013-access-model-and-invitations.md) for the decisions behind this design.

## Database (5 additive migrations, `2026_12_07_100100`–`100500`)
- **`tenant_memberships`** gains:
  - `public_id`, backfilled, then made unique;
  - `branch_scope` (`all`/`selected`, default `all`);
  - `deactivated_at` and `deactivated_by`.
- **`roles`** gains `public_id`, backfilled, then made unique.
- **`membership_branches`** has composite FKs `(tenant_id, membership_id)` (cascade) and `(tenant_id, branch_id)`
  (restrict).
- **`employee_profiles`**: unique per membership, and `employee_number` is unique per restaurant.
- **`employee_invitations`**:
  - `token_hash` (SHA-256), JSON role and branch ids, expiry, send tracking, accept/revoke columns;
  - a generated `pending_email` with a unique key per open invitation;
  - a composite FK to the resulting membership.

## Domain
- **Enums:** `BranchScope`, `EmploymentStatus`, `InvitationStatus`. `MembershipStatus` and `BranchStatus` gained
  labels and badges.
- **Models:** `EmployeeProfile`, `EmployeeInvitation` (`hashToken`, `status`, `isUsable`, `isFor`).
  - `TenantMembership`: `branches()`, `profile()`, route key `public_id`.
  - `Role`: route key `public_id`, `isCustom()`.
  - `Branch`: `memberships()`.
- **`PermissionCatalog`:** 9 platform codes (3 new) and 47 restaurant codes. `OWNER_ONLY = ['subscription.manage']`.
  `assignableTenantPermissions()`.
- **`TenantAccessService`:**
  - `can(user, code, ?tenant, ?branch)`;
  - `canAccessBranch()`;
  - `branchIds()` (`null` means all branches);
  - `membershipFor()`.
- **`AccessAuthority`:** `permissionsOf`, `assertCanAssignRoles`, `assertCanGrantPermissions`,
  `assertCanAssignBranches`, `canManage`, `assignableRoles`.
- **`EmployeeService`:**
  - Every method runs in a transaction, locks the rows it decides on, checks authority, writes an audit record, and
    dispatches events and mail after commit.
  - `accept()` locks the invitation row, checks the recipient, the account status and the inviter's current
    authority, then joins or re-joins the member.
  - `transferOwnership()` locks the tenant row and asserts that exactly one owner remains.
- **`RoleService`:** custom roles only. Codes are `custom_<slug>`. Permissions must be held by the editor and cannot
  be owner-only. A role in use cannot be deleted.
- **`BranchService`:** create, update, setStatus, makePrimary (tenant row lock), delete (refused when the branch is
  primary or has staff assigned).
- **`PlatformUserService`:** suspends or reactivates accounts, never one's own and never a platform Owner's.
- **Events:** `EmployeeInvited` and `EmployeeAccessChanged`, both dispatched after commit and carrying ids only.
- **Notifications:**
  - `EmployeeInvitationNotification`: queued, encrypted, in the restaurant's language.
  - `AddedToRestaurantNotification`.
- **Exceptions:** `PrivilegeEscalation` (an AuthorizationException, so it returns 403), plus domain exceptions shown
  as form errors.

## HTTP and Livewire
- **Middleware:**
  - `EnsurePermission` (`tenant.permission:a,b`);
  - `EnsureBranchAccess` (`tenant.branch[:param]`, placed after `SubstituteBindings` in the priority list).
  - Both are added to Livewire's persistent middleware.
- **Policies:** `TenantMembershipPolicy`, `RolePolicy`, `BranchPolicy`, `EmployeeInvitationPolicy`, `UserPolicy`,
  registered in `AppServiceProvider`.
- **Rate limiters:** `invitations` (30/h per user) and `invitation-accept` (10/min).
- **Route binding:** `{role}` is bound in `AppServiceProvider` to system roles or this restaurant's own roles. It is
  registered there rather than in the route file so that it survives `route:cache`.
- **Controllers:** `Tenant\EmployeeController`, `Tenant\RoleController`, `Tenant\BranchController`,
  `Onboarding\InvitationController`, `Platform\UserController`. Form requests live in `app/Http/Requests/Tenant`.
- **Livewire:** `Tenant\EmployeeTable` (search and status/branch filters, deactivate and reactivate),
  `Tenant\InvitationTable` (re-send and revoke), `Platform\UserTable`. Every action re-authorizes against the record.
- **Navigation:** platform Users; tenant Employees, Roles and Branches.

## Other changes
- `NewPasswordController` marks the email verified after a successful reset.
- `SecurityHeaders` keeps a controller's stricter `Referrer-Policy`.
- `partials/flash` shows `session('error')`.
- 214 new Swahili strings.
- `TestCase` gained the helpers `addBranch`, `limitToBranches` and `tenantUrl`.

## Bugs found by the new tests and fixed before commit
1. `EmployeeService::saveProfile` used `firstOrNew` with a guarded attribute, which threw a mass-assignment error.
   It now finds the profile or creates a new one.
2. The invitation page's `Referrer-Policy: no-referrer` was overwritten by the global `SecurityHeaders`
   middleware.
