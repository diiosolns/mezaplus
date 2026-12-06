<?php

namespace Tests\Feature\Platform;

use App\Models\Platform\PlatformSetting;
use App\Services\Platform\PlatformSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PlatformSettingsServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_values_round_trip_with_types(): void
    {
        $service = app(PlatformSettingsService::class);
        $service->set('demo.flag', true);
        $service->set('demo.list', ['a', 'b']);

        $this->assertTrue($service->get('demo.flag'));
        $this->assertSame(['a', 'b'], $service->get('demo.list'));
        $this->assertSame('fallback', $service->get('missing', 'fallback'));
    }

    public function test_cache_is_invalidated_only_after_commit(): void
    {
        $service = app(PlatformSettingsService::class);
        $service->all();
        $this->assertTrue(Cache::has(PlatformSettingsService::CACHE_KEY));

        DB::beginTransaction();
        $service->set('contact.email', 'inside@example.com');
        $this->assertTrue(Cache::has(PlatformSettingsService::CACHE_KEY), 'cache must survive until commit');
        DB::rollBack();

        $this->assertSame('support@mezaplus.nizybit.pw', $service->contactDetails()->email);
        $this->assertNull(PlatformSetting::where('setting_value', '"inside@example.com"')->first());

        $service->set('contact.email', 'after@example.com');
        $this->assertFalse(Cache::has(PlatformSettingsService::CACHE_KEY));
        $this->assertSame('after@example.com', $service->contactDetails()->email);
    }

    public function test_contact_falls_back_to_config_when_not_seeded(): void
    {
        PlatformSetting::query()->delete();
        Cache::forget(PlatformSettingsService::CACHE_KEY);
        config(['mezaplus.contact_defaults.email' => 'config@example.com']);

        $this->assertSame('config@example.com', app(PlatformSettingsService::class)->contactDetails()->email);
    }
}
