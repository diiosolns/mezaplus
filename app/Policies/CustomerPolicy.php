<?php

namespace App\Policies;

use App\Models\Customer\Customer;
use App\Models\User;
use App\Services\Access\TenantAccessService;

/**
 * Customers (SRS §08 customers.*, ADR-0019 §10). Seeing the list and a customer needs
 * customers.view (contact details masked); full contact details, changes, blocking and erasure
 * need customers.manage; downloading a customer's data needs customers.export.
 */
class CustomerPolicy
{
    public function __construct(private readonly TenantAccessService $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->can($user, 'customers.view');
    }

    public function view(User $user, Customer $customer): bool
    {
        return $this->access->can($user, 'customers.view');
    }

    /** Full phone and email instead of the masked forms. */
    public function viewContact(User $user, Customer $customer): bool
    {
        return $this->access->can($user, 'customers.manage');
    }

    public function update(User $user, Customer $customer): bool
    {
        return $this->access->can($user, 'customers.manage');
    }

    public function export(User $user, Customer $customer): bool
    {
        return $this->access->can($user, 'customers.export');
    }
}
