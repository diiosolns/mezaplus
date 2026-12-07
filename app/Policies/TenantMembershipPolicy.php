<?php

namespace App\Policies;

use App\Models\Tenancy\TenantMembership;
use App\Models\User;
use App\Services\Access\AccessAuthority;
use App\Services\Access\TenantAccessService;
use App\Support\TenantContext;

/**
 * Employees (memberships) inside the tenant in context (SRS §08 employees.*). Managing
 * someone also requires authority over them (AccessAuthority): never the owner, never
 * yourself, never someone with more permissions or branches than you.
 */
class TenantMembershipPolicy
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantAccessService $access,
        private readonly AccessAuthority $authority,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'employees.view');
    }

    public function view(User $user, TenantMembership $membership): bool
    {
        return $this->inContext($membership) && $this->access->can($user, 'employees.view');
    }

    public function create(User $user): bool
    {
        return $this->access->can($user, 'employees.create');
    }

    public function update(User $user, TenantMembership $membership): bool
    {
        return $this->manages($user, $membership) && $this->access->can($user, 'employees.update');
    }

    public function deactivate(User $user, TenantMembership $membership): bool
    {
        return $this->manages($user, $membership) && $this->access->can($user, 'employees.deactivate');
    }

    /** Only the owner may hand ownership to another active member. */
    public function transferOwnershipTo(User $user, TenantMembership $membership): bool
    {
        $tenant = $this->context->tenant();
        $actor = $tenant !== null ? $this->access->membershipFor($user, $tenant) : null;

        return $actor !== null && $actor->is_owner && $this->inContext($membership)
            && $membership->id !== $actor->id && $membership->isActive();
    }

    private function manages(User $user, TenantMembership $membership): bool
    {
        $tenant = $this->context->tenant();
        $actor = $tenant !== null ? $this->access->membershipFor($user, $tenant) : null;

        return $actor !== null && $this->inContext($membership) && $this->authority->canManage($actor, $membership);
    }

    private function inContext(TenantMembership $membership): bool
    {
        return $membership->tenant_id === $this->context->id();
    }
}
