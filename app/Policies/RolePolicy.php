<?php

namespace App\Policies;

use App\Enums\Access\PermissionScope;
use App\Models\Access\Role;
use App\Models\User;
use App\Services\Access\AccessAuthority;
use App\Services\Access\TenantAccessService;
use App\Support\TenantContext;

/** Restaurant roles (SRS §08 roles.view / roles.manage; custom roles only are editable). */
class RolePolicy
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantAccessService $access,
        private readonly AccessAuthority $authority,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'roles.view');
    }

    public function view(User $user, Role $role): bool
    {
        return $this->usableHere($role) && $this->access->can($user, 'roles.view');
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, 'roles.manage');
    }

    public function update(User $user, Role $role): bool
    {
        if (! $role->isCustom() || $role->tenant_id !== $this->context->id() || ! $this->access->can($user, 'roles.manage')) {
            return false;
        }

        $actor = $this->access->membershipFor($user, $this->context->tenantOrFail('role policy'));
        $held = $actor !== null ? $this->authority->permissionsOf($actor) : [];

        return array_diff($role->permissions()->pluck('code')->all(), $held) === [];
    }

    public function delete(User $user, Role $role): bool
    {
        return $this->update($user, $role);
    }

    private function usableHere(Role $role): bool
    {
        $tenantId = $this->context->id();

        return $role->scope === PermissionScope::Tenant
            && ($role->tenant_id === null || $role->tenant_id === $tenantId);
    }
}
