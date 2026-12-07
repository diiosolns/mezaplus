<?php

namespace App\Services\Access;

use App\Enums\Access\PermissionScope;
use App\Exceptions\Access\PrivilegeEscalation;
use App\Exceptions\Access\RoleProtected;
use App\Models\Access\Permission;
use App\Models\Access\Role;
use App\Models\Tenancy\TenantMembership;
use App\Models\User;
use App\Services\Audit\AuditService;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Restaurant custom roles (SRS §03 "custom roles", ADR-0013). System roles are defined in
 * code (PermissionCatalog) and are read-only here; they can be cloned into a custom role.
 * An actor can only put permissions they hold into a role, and can only edit or delete a
 * role whose current permissions they hold. Owner-only permissions never enter a role.
 */
class RoleService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantAccessService $access,
        private readonly AccessAuthority $authority,
        private readonly AuditService $audit,
    ) {}

    /** @param  list<string>  $permissionCodes */
    public function create(string $name, ?string $description, array $permissionCodes, User $actor): Role
    {
        $tenant = $this->context->tenantOrFail('create role');

        return DB::transaction(function () use ($tenant, $name, $description, $permissionCodes, $actor): Role {
            $actorMembership = $this->actorMembership($actor);
            $codes = array_values(array_unique($permissionCodes));
            $this->authority->assertCanGrantPermissions($actorMembership, $codes);

            $role = new Role(['name' => $name, 'code' => $this->uniqueCode($tenant->id, $name), 'scope' => PermissionScope::Tenant, 'description' => $description]);
            $role->forceFill(['tenant_id' => $tenant->id, 'is_system' => false])->save();
            $role->permissions()->sync($this->permissionIds($codes));

            $this->audit->record('role.created', $role, ['name' => $name, 'permissions' => $codes], actor: $actor);

            return $role;
        });
    }

    /** @param  list<string>  $permissionCodes */
    public function update(Role $role, string $name, ?string $description, array $permissionCodes, User $actor): Role
    {
        $tenant = $this->context->tenantOrFail('update role');

        return DB::transaction(function () use ($tenant, $role, $name, $description, $permissionCodes, $actor): Role {
            $locked = $this->lockCustomRole($role, $tenant->id);
            $actorMembership = $this->actorMembership($actor);
            $codes = array_values(array_unique($permissionCodes));
            $before = $locked->permissions()->pluck('code')->all();

            $this->authority->assertCanGrantPermissions($actorMembership, $codes);
            $this->authority->assertCanGrantPermissions($actorMembership, $before);

            $locked->forceFill(['name' => $name, 'description' => $description])->save();
            $locked->permissions()->sync($this->permissionIds($codes));

            $this->audit->record('role.updated', $locked, [
                'name' => $name,
                'added' => array_values(array_diff($codes, $before)),
                'removed' => array_values(array_diff($before, $codes)),
            ], actor: $actor);

            return $locked;
        });
    }

    public function delete(Role $role, User $actor): void
    {
        $tenant = $this->context->tenantOrFail('delete role');

        DB::transaction(function () use ($tenant, $role, $actor): void {
            $locked = $this->lockCustomRole($role, $tenant->id);
            $this->authority->assertCanGrantPermissions($this->actorMembership($actor), $locked->permissions()->pluck('code')->all());

            if (DB::table('membership_roles')->where('role_id', $locked->id)->exists()) {
                throw new RoleProtected(__('This role is assigned to employees. Change their roles first.'));
            }

            $this->audit->record('role.deleted', $locked, ['name' => $locked->name, 'code' => $locked->code], actor: $actor);
            $locked->delete();
        });
    }

    public function isAssignable(Role $role): bool
    {
        return $role->scope === PermissionScope::Tenant;
    }

    private function lockCustomRole(Role $role, int $tenantId): Role
    {
        $locked = Role::query()->whereKey($role->id)->lockForUpdate()->first();

        if ($locked === null || $locked->tenant_id !== $tenantId) {
            throw PrivilegeEscalation::because('role-not-in-tenant');
        }

        if (! $locked->isCustom()) {
            throw new RoleProtected(__('System roles cannot be edited. Clone the role to customise it.'));
        }

        return $locked;
    }

    private function actorMembership(User $actor): TenantMembership
    {
        $membership = $this->access->activeMembership($actor, $this->context->tenantOrFail('role change'));

        return $membership ?? throw PrivilegeEscalation::because('actor-not-member');
    }

    /** @param  list<string>  $codes  @return list<int> */
    private function permissionIds(array $codes): array
    {
        return Permission::query()->where('scope', PermissionScope::Tenant->value)->whereIn('code', $codes)->pluck('id')->all();
    }

    private function uniqueCode(int $tenantId, string $name): string
    {
        $base = Str::limit(Str::slug($name, '_') ?: 'role', 40, '');
        $code = 'custom_'.$base;
        $n = 2;

        while (Role::query()->where('scope', PermissionScope::Tenant->value)->where('tenant_id', $tenantId)->where('code', $code)->exists()) {
            $code = 'custom_'.$base.'_'.$n++;
        }

        return $code;
    }
}
