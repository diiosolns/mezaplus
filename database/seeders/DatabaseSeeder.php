<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Local/default seeding. Safe to run repeatedly; never creates users or passwords.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ProductionSeeder::class);
    }
}
