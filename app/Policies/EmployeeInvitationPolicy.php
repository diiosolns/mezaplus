<?php

namespace App\Policies;

use App\Models\Tenancy\EmployeeInvitation;
use App\Models\User;
use App\Services\Access\TenantAccessService;
use App\Support\TenantContext;

/**
 * Invitations need employees.create. Whether the actor has authority over the invited
 * roles and branches is enforced again by EmployeeService on every action.
 */
class EmployeeInvitationPolicy
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantAccessService $access,
    ) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'employees.view');
    }

    public function manage(User $user, EmployeeInvitation $invitation): bool
    {
        return $invitation->tenant_id === $this->context->id() && $this->access->can($user, 'employees.create');
    }
}
