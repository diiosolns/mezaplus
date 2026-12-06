<?php

namespace Database\Factories\Tenancy;

use App\Models\Tenancy\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Tenant-owned: create inside tenant context (TestCase::inTenant()).
 *
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    protected $model = Branch::class;

    public function definition(): array
    {
        $name = fake()->unique()->city();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.strtolower(Str::random(4)),
            'address' => fake()->streetAddress(),
            'phone' => null,
        ];
    }
}
