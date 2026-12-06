<?php

namespace Database\Seeders;

use App\Services\Platform\PlatformSettingsService;
use Illuminate\Database\Seeder;

class PlatformSettingsSeeder extends Seeder
{
    public function run(PlatformSettingsService $settings): void
    {
        $settings->seedDefault(PlatformSettingsService::CONTACT_PHONE, (string) config('mezaplus.contact_defaults.phone'));
        $settings->seedDefault(PlatformSettingsService::CONTACT_EMAIL, (string) config('mezaplus.contact_defaults.email'));
    }
}
