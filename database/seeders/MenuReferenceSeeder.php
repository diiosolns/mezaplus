<?php

namespace Database\Seeders;

use App\Models\Menu\Allergen;
use Illuminate\Database\Seeder;

/**
 * Shared allergen list (SRS §07.4, ADR-0016). Inserts missing codes only; never changes or
 * removes rows, so it is safe to run on every deployment.
 */
class MenuReferenceSeeder extends Seeder
{
    public function run(): void
    {
        $order = 0;
        foreach ((array) config('menu.allergens') as $code => $name) {
            $order++;
            if (! Allergen::query()->where('code', $code)->exists()) {
                $allergen = new Allergen;
                $allergen->forceFill(['code' => $code, 'name' => $name, 'sort_order' => $order])->save();
            }
        }
    }
}
