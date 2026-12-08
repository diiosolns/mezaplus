<?php

namespace App\Policies;

use App\Models\Loyalty\LoyaltyProgram;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use App\Support\TenantContext;

/**
 * Loyalty programmes and rewards (SRS §08 loyalty.*, ADR-0020 §1, §16). Seeing them needs
 * loyalty.view; creating and changing the programme, its rewards and its lifecycle need
 * loyalty.configure and all-branch scope, because a programme runs at several branches.
 * Awarding, redeeming and adjusting are checked per branch in the loyalty services.
 */
class LoyaltyProgramPolicy
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantAccessService $access,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'loyalty.view');
    }

    public function view(User $user, LoyaltyProgram $program): bool
    {
        return $this->access->can($user, 'loyalty.view');
    }

    public function create(User $user): bool
    {
        return $this->configures($user);
    }

    public function update(User $user, LoyaltyProgram $program): bool
    {
        return $this->configures($user);
    }

    private function configures(User $user): bool
    {
        if (! $this->access->can($user, 'loyalty.configure')) {
            return false;
        }
        $tenant = $this->context->tenant();
        $membership = $tenant !== null ? $this->access->membershipFor($user, $tenant) : null;

        return $membership !== null && $this->access->branchIds($membership) === null;
    }
}
