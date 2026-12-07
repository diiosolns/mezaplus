<?php

namespace App\Policies;

use App\Models\Menu\Menu;
use App\Models\Tenancy\Branch;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use App\Support\TenantContext;

/**
 * Menus, categories, items, modifiers and tags (SRS §08 menus.*, ADR-0016). The menu is
 * shared by every branch, so changing it needs all-branch scope; a member limited to some
 * branches may only change prices and availability at those branches (setBranchAvailability).
 */
class MenuPolicy
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantAccessService $access,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'menus.view');
    }

    public function view(User $user, Menu $menu): bool
    {
        return $this->access->can($user, 'menus.view');
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, 'menus.create') && $this->hasAllBranches($user);
    }

    public function update(User $user, ?Menu $menu = null): bool
    {
        return $this->access->can($user, 'menus.update') && $this->hasAllBranches($user);
    }

    public function publish(User $user, Menu $menu): bool
    {
        return $this->access->can($user, 'menus.publish') && $this->hasAllBranches($user);
    }

    public function delete(User $user, ?Menu $menu = null): bool
    {
        return $this->access->can($user, 'menus.delete') && $this->hasAllBranches($user);
    }

    /** Branch prices and availability: menus.update within the member's branch scope. */
    public function setBranchAvailability(User $user, Branch $branch): bool
    {
        return $this->access->can($user, 'menus.update', branch: $branch);
    }

    private function hasAllBranches(User $user): bool
    {
        $tenant = $this->context->tenant();
        $membership = $tenant !== null ? $this->access->membershipFor($user, $tenant) : null;

        return $membership !== null && $this->access->branchIds($membership) === null;
    }
}
