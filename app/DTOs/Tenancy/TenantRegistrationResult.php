<?php

namespace App\DTOs\Tenancy;

use App\Models\Menu\Menu;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Models\Tenancy\TenantMembership;
use App\Models\User;

final readonly class TenantRegistrationResult
{
    public function __construct(
        public Tenant $tenant,
        public User $owner,
        public TenantMembership $membership,
        public Branch $branch,
        public Menu $menu,
        public bool $ownerCreated,
    ) {}
}
