<?php

namespace App\Policies;

use App\Models\Campaign\Campaign;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use App\Support\TenantContext;

/**
 * Campaigns (SRS §08 campaigns.*, ADR-0018 §14). Seeing them needs campaigns.view; creating,
 * changing, publishing and pausing also need all-branch scope, because an offer can run at
 * several branches.
 */
class CampaignPolicy
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantAccessService $access,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'campaigns.view');
    }

    public function view(User $user, Campaign $campaign): bool
    {
        return $this->access->can($user, 'campaigns.view');
    }

    public function create(User $user): bool
    {
        return $this->manages($user, 'campaigns.create');
    }

    public function update(User $user, Campaign $campaign): bool
    {
        return $this->manages($user, 'campaigns.update');
    }

    public function publish(User $user, Campaign $campaign): bool
    {
        return $this->manages($user, 'campaigns.publish');
    }

    /** Pause, resume and end. */
    public function pause(User $user, Campaign $campaign): bool
    {
        return $this->manages($user, 'campaigns.pause');
    }

    public function archive(User $user, Campaign $campaign): bool
    {
        return $this->manages($user, 'campaigns.update');
    }

    private function manages(User $user, string $permission): bool
    {
        if (! $this->access->can($user, $permission)) {
            return false;
        }
        $tenant = $this->context->tenant();
        $membership = $tenant !== null ? $this->access->membershipFor($user, $tenant) : null;

        return $membership !== null && $this->access->branchIds($membership) === null;
    }
}
