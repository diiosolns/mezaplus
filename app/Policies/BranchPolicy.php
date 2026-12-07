<?php

namespace App\Policies;

use App\Models\Tenancy\Branch;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use App\Support\TenantContext;

/**
 * Branches (SRS §08 branches.*) with branch scope applied independently: a member limited
 * to selected branches only sees and edits those, and cannot create or delete branches
 * (a new branch would be outside their scope).
 */
class BranchPolicy
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantAccessService $access,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'branches.view');
    }

    public function view(User $user, Branch $branch): bool
    {
        return $this->access->can($user, 'branches.view', branch: $branch);
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, 'branches.create') && $this->hasAllBranches($user);
    }

    public function update(User $user, Branch $branch): bool
    {
        return $this->access->can($user, 'branches.update', branch: $branch);
    }

    public function delete(User $user, Branch $branch): bool
    {
        return $this->access->can($user, 'branches.delete', branch: $branch) && $this->hasAllBranches($user);
    }

    /** Making a branch primary affects the whole restaurant. */
    public function makePrimary(User $user, Branch $branch): bool
    {
        return $this->access->can($user, 'branches.update', branch: $branch) && $this->hasAllBranches($user);
    }

    private function hasAllBranches(User $user): bool
    {
        $tenant = $this->context->tenant();
        $membership = $tenant !== null ? $this->access->membershipFor($user, $tenant) : null;

        return $membership !== null && $this->access->branchIds($membership) === null;
    }
}
