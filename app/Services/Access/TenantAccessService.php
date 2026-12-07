<?php

namespace App\Services\Access;

use App\Enums\Access\BranchScope;
use App\Enums\Access\PermissionScope;
use App\Enums\Tenancy\MembershipStatus;
use App\Models\Scopes\TenantScope;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Models\Tenancy\TenantMembership;
use App\Models\User;
use App\Support\Access\PermissionCatalog;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * SRS §10 TenantAccessService::can(user, permission): restaurant authorization.
 *
 * A user holds a tenant permission only through an active membership of the tenant in
 * context, via its roles; the owner membership holds every tenant permission. Fails
 * closed: no context, unknown code, platform code, inactive user or membership → denied.
 * Platform roles grant nothing here.
 *
 * Branch scope (SRS §02 "branch boundary", ADR-0013) applies independently of
 * permissions: owners and `all`-scope memberships reach every branch of their tenant;
 * `selected`-scope memberships only their membership_branches rows (none → no branch).
 */
class TenantAccessService
{
    public function __construct(private readonly TenantContext $context) {}

    public function can(?User $user, string $permission, ?Tenant $tenant = null, ?Branch $branch = null): bool
    {
        if ($branch !== null && ! $this->canAccessBranch($user, $branch, $tenant)) {
            return false;
        }

        if ($user === null || ! $user->isActive()) {
            return false;
        }

        if (PermissionCatalog::scopeOf($permission) !== PermissionScope::Tenant) {
            return false;
        }

        $tenant ??= $this->context->tenant();

        if ($tenant === null) {
            return false;
        }

        $current = $this->context->membership();
        $usesContextMembership = $current !== null
            && $current->tenant_id === $tenant->id
            && $current->user_id === $user->id;

        $membership = $usesContextMembership ? $current : $this->activeMembership($user, $tenant);

        if ($membership === null || ! $membership->isActive()) {
            return false;
        }

        if ($membership->is_owner) {
            return true;
        }

        $codes = $usesContextMembership
            ? $this->context->rememberPermissions(fn () => $this->permissionCodes($membership))
            : $this->permissionCodes($membership);

        return in_array($permission, $codes, true);
    }

    /** Whether the user may act in this branch of the tenant (independent of permissions). */
    public function canAccessBranch(?User $user, Branch $branch, ?Tenant $tenant = null): bool
    {
        if ($user === null || ! $user->isActive()) {
            return false;
        }

        $tenant ??= $this->context->tenant();

        if ($tenant === null || $branch->tenant_id !== $tenant->id) {
            return false;
        }

        $membership = $this->membershipFor($user, $tenant);

        if ($membership === null || ! $membership->isActive()) {
            return false;
        }

        $ids = $this->branchIds($membership);

        return $ids === null || in_array($branch->id, $ids, true);
    }

    /**
     * Branch ids the membership may act in; null means every branch of the tenant.
     *
     * @return list<int>|null
     */
    public function branchIds(TenantMembership $membership): ?array
    {
        if ($membership->is_owner || $membership->branch_scope === BranchScope::All) {
            return null;
        }

        return DB::table('membership_branches')
            ->where('tenant_id', $membership->tenant_id)
            ->where('membership_id', $membership->id)
            ->pluck('branch_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /** The user's active membership of the tenant, reusing the request's when it matches. */
    public function membershipFor(User $user, Tenant $tenant): ?TenantMembership
    {
        $current = $this->context->membership();

        if ($current !== null && $current->tenant_id === $tenant->id && $current->user_id === $user->id) {
            return $current;
        }

        return $this->activeMembership($user, $tenant);
    }

    public function activeMembership(User $user, Tenant $tenant): ?TenantMembership
    {
        return TenantMembership::withoutGlobalScope(TenantScope::class)
            ->where('tenant_id', $tenant->id)
            ->where('user_id', $user->id)
            ->where('status', MembershipStatus::Active->value)
            ->first();
    }

    /** @return list<string> */
    public function permissionCodes(TenantMembership $membership): array
    {
        if ($membership->is_owner) {
            return array_keys(PermissionCatalog::tenantPermissions());
        }

        return DB::table('membership_roles')
            ->join('roles', 'roles.id', '=', 'membership_roles.role_id')
            ->join('role_permissions', 'role_permissions.role_id', '=', 'roles.id')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('membership_roles.tenant_id', $membership->tenant_id)
            ->where('membership_roles.membership_id', $membership->id)
            ->where('roles.scope', PermissionScope::Tenant->value)
            ->where(fn ($q) => $q->whereNull('roles.tenant_id')->orWhere('roles.tenant_id', $membership->tenant_id))
            ->where('permissions.scope', PermissionScope::Tenant->value)
            ->distinct()
            ->pluck('permissions.code')
            ->all();
    }
}
