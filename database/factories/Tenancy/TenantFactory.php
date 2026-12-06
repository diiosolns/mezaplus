<?php

namespace Database\Factories\Tenancy;

use App\Enums\Tenancy\TenantStatus;
use App\Models\Tenancy\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Tenant> */
class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::limit(Str::slug($name), 40, '').'-'.strtolower(Str::random(5)),
            'business_type' => 'restaurant',
            'timezone' => 'Africa/Dar_es_Salaam',
            'currency' => 'TZS',
            'locale' => 'en',
        ];
    }

    public function status(TenantStatus $status): static
    {
        return $this->afterMaking(fn (Tenant $t) => $t->forceFill([
            'status' => $status,
            'activated_at' => $status === TenantStatus::Pending ? null : now(),
            'suspended_at' => $status === TenantStatus::Suspended ? now() : null,
            'archived_at' => $status === TenantStatus::Archived ? now() : null,
        ]));
    }

    public function active(): static
    {
        return $this->status(TenantStatus::Active);
    }

    public function pending(): static
    {
        return $this->status(TenantStatus::Pending);
    }

    public function suspended(): static
    {
        return $this->status(TenantStatus::Suspended);
    }

    public function archived(): static
    {
        return $this->status(TenantStatus::Archived);
    }
}
