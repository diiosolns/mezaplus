<?php

namespace App\Services\Access;

use App\Enums\Access\BranchScope;
use App\Enums\Access\PermissionScope;
use App\Exceptions\Access\PrivilegeEscalation;
use App\Models\Access\Role;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\TenantMembership;
use App\Support\Access\PermissionCatalog;
use Illuminate\Support\Collection;

/**
 * Anti-escalation rules for restaurant access changes (SRS §12 "employee abuse",
 * ADR-0013). An actor may only:
 *  - assign roles whose permissions are all permissions the actor holds, never the
 *    system Owner role and never owner-only permissions;
 *  - assign branches within the actor's own branch scope;
 *  - manage an employee whose permissions and branches lie within the actor's own,
 *    who is not the owner and not the actor;
 *  - build custom roles from permissions the actor holds.
 * Every method throws PrivilegeEscalation (403) on violation; nothing is partially applied.
 */
class AccessAuthority
{
    public function __construct(private readonly TenantAccessService $access) {}

    /** @return list<string> */
    public function permissionsOf(TenantMembership $membership): array
    {
        return $this->access->permissionCodes($membership);
    }

    /** @param  iterable<Role>  $roles */
    public function assertCanAssignRoles(TenantMembership $actor, iterable $roles): void
    {
        $held = $this->permissionsOf($actor);

        foreach ($roles as $role) {
            if ($role->scope !== PermissionScope::Tenant
                || ($role->tenant_id !== null && $role->tenant_id !== $actor->tenant_id)
                || ($role->is_system && $role->code === PermissionCatalog::TENANT_OWNER)) {
                throw PrivilegeEscalation::because('role-not-assignable');
            }

            $codes = $role->permissions()->pluck('code')->all();

            if (array_intersect($codes, PermissionCatalog::OWNER_ONLY) !== [] || array_diff($codes, $held) !== []) {
                throw PrivilegeEscalation::because('role-exceeds-actor');
            }
        }
    }

    /** @param  list<string>  $codes */
    public function assertCanGrantPermissions(TenantMembership $actor, array $codes): void
    {
        if (array_diff($codes, PermissionCatalog::assignableTenantPermissions()) !== []
            || array_diff($codes, $this->permissionsOf($actor)) !== []) {
            throw PrivilegeEscalation::because('permissions-exceed-actor');
        }
    }

    /** @param  Collection<int, Branch>|list<Branch>  $branches */
    public function assertCanAssignBranches(TenantMembership $actor, BranchScope $scope, iterable $branches): void
    {
        $actorBranches = $this->access->branchIds($actor);

        if ($actorBranches === null) {
            foreach ($branches as $branch) {
                if ($branch->tenant_id !== $actor->tenant_id) {
                    throw PrivilegeEscalation::because('branch-not-in-tenant');
                }
            }

            return;
        }

        if ($scope === BranchScope::All) {
            throw PrivilegeEscalation::because('branch-scope-exceeds-actor');
        }

        foreach ($branches as $branch) {
            if ($branch->tenant_id !== $actor->tenant_id || ! in_array($branch->id, $actorBranches, true)) {
                throw PrivilegeEscalation::because('branch-exceeds-actor');
            }
        }
    }

    public function canManage(TenantMembership $actor, TenantMembership $target): bool
    {
        if ($actor->tenant_id !== $target->tenant_id || $actor->id === $target->id || $target->is_owner) {
            return false;
        }

        if ($actor->is_owner) {
            return true;
        }

        if (array_diff($this->permissionsOf($target), $this->permissionsOf($actor)) !== []) {
            return false;
        }

        $actorBranches = $this->access->branchIds($actor);

        if ($actorBranches === null) {
            return true;
        }

        $targetBranches = $this->access->branchIds($target);

        return $targetBranches !== null && array_diff($targetBranches, $actorBranches) === [];
    }

    public function assertCanManage(TenantMembership $actor, TenantMembership $target): void
    {
        if (! $this->canManage($actor, $target)) {
            throw PrivilegeEscalation::because('target-exceeds-actor');
        }
    }

    /**
     * Roles the actor may hand out (for forms): tenant roles within the actor's authority.
     *
     * @return Collection<int, Role>
     */
    public function assignableRoles(TenantMembership $actor): Collection
    {
        $held = $this->permissionsOf($actor);

        return Role::query()->forTenant($actor->tenant_id)
            ->with('permissions:id,code')
            ->orderByDesc('is_system')->orderBy('name')
            ->get()
            ->reject(fn (Role $role) => $role->is_system && $role->code === PermissionCatalog::TENANT_OWNER)
            ->filter(function (Role $role) use ($held): bool {
                $codes = $role->permissions->pluck('code')->all();

                return array_intersect($codes, PermissionCatalog::OWNER_ONLY) === [] && array_diff($codes, $held) === [];
            })
            ->values();
    }
}
