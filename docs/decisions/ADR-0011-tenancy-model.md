# ADR-0011: Tenancy model and tenant context

**Status:** Accepted (Phase 02).

## Context
SRS §02: one shared database, each tenant a restaurant business, path-based tenancy, mandatory `tenant_id`,
scoped queries/relationships/binding/caches/exports/Livewire actions, explicit context in jobs and exports,
composite tenant-aware foreign keys where practical (§07.9, §12).

## Decision
- **Context.** `App\Support\TenantContext` is a scoped container binding holding tenant, membership and source. It is
  cleared at the start of every HTTP request (`TrackRequestContext`) and around every job on non-sync queue
  connections (`JobProcessing`/`JobProcessed`/`JobExceptionOccurred` listeners; the worker also forgets scoped
  instances). It is only set explicitly: `ResolveTenant`, Livewire `TenantAware` hydration, the `WithTenantContext`
  job middleware, or `TenantContext::run()` (which restores the previous context even on exceptions).
- **Tenant-owned models** use `BelongsToTenant`: a global `TenantScope` that matches **nothing** without context
  (fail closed); `tenant_id` filled from context on create and rejected if different (`TenantMismatch`); `tenant_id`
  immutable. Platform-wide reads must use the named bypass `Model::acrossTenants()`. Relations defined on `Tenant`
  and `User` (memberships) bypass the context scope because they are already constrained by their foreign key.
- **Routing.** `/app/{tenant}` with `{tenant}` = slug. Middleware `web, auth, active, verified, tenant.resolve,
  tenant.membership` on the group, `tenant.active[:setup]` and `can:<permission>` per route. `ResolveTenant` is
  placed before `SubstituteBindings` in the priority list, so child route models bind inside the tenant scope
  (another tenant's record → 404). `tenant.membership` runs before `tenant.active` so non-members learn nothing
  about a tenant's status (404). This order deviates from the SRS §09.2 listing (resolve, active, membership)
  deliberately.
- **Database.** Tenant-owned tables have a `(tenant_id, id)` unique key as the target of composite foreign keys
  (`membership_roles (tenant_id, membership_id) → tenant_memberships (tenant_id, id)` now; Phase 03+ follow the same
  pattern). Per-tenant uniqueness: `(tenant_id, user_id)`, `(tenant_id, slug)`, `(tenant_id, setting_key)`.
  `branches.primary_tenant_id` (generated) enforces one primary branch per tenant.
- **Cache.** `TenantCache` prefixes every key with `tenant:{id}:` and throws without context. Writes invalidate after
  commit.
- **Jobs.** Tenant jobs use the `TenantAware` trait (captures the tenant id at dispatch — explicitly or from context,
  failing if neither) and the `WithTenantContext` middleware (re-establishes context, deletes the job if the tenant no
  longer exists). Exports (Phase 11) must use the same pattern.
- **Livewire.** Tenant components use the `TenantAware` concern: tenant public id captured in a `#[Locked]` property;
  every subsequent request re-checks tenant, active membership and tenant status (and refuses a mismatching context).
  The three tenant middleware are also registered as Livewire persistent middleware.

## Consequences
- Forgetting context makes queries return nothing rather than leak data; tests cover this.
- Platform reporting code must opt in with `acrossTenants()`, which keeps cross-tenant reads greppable and reviewable.
- Roles are not tenant-scoped by the global scope (system roles are shared); `Role::forTenant()` must be used, and
  the access service validates role scope/tenant on every check.
