<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Reference data required in every environment (SRS §13: db:seed --class=ProductionSeeder --force).
 * Idempotent: inserts missing rows only and never overwrites values an operator changed.
 */
class ProductionSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            PlatformSettingsSeeder::class,
            AccessCatalogSeeder::class,
            BillingCatalogSeeder::class,
            MenuReferenceSeeder::class,
        ]);
    }
}
