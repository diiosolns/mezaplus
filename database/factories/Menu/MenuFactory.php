<?php

namespace Database\Factories\Menu;

use App\Models\Menu\Menu;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Tenant-owned: create inside tenant context (TestCase::inTenant()).
 *
 * @extends Factory<Menu>
 */
class MenuFactory extends Factory
{
    protected $model = Menu::class;

    public function definition(): array
    {
        $name = fake()->randomElement(['Breakfast', 'Lunch', 'Dinner', 'Drinks']).' '.fake()->unique()->numberBetween(1, 99999);

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'sort_order' => 0,
        ];
    }
}
