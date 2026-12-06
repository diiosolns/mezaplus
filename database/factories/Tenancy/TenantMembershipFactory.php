<?php

namespace Database\Factories\Tenancy;

use App\Models\Tenancy\TenantMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Tenant-owned: create inside tenant context (TestCase::inTenant()).
 *
 * @extends Factory<TenantMembership>
 */
class TenantMembershipFactory extends Factory
{
    protected $model = TenantMembership::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'is_owner' => false,
            'status' => 'active',
            'joined_at' => now(),
        ];
    }

    public function owner(): static
    {
        return $this->state(['is_owner' => true]);
    }

    public function inactive(): static
    {
        return $this->state(['status' => 'inactive']);
    }
}
