<?php

namespace App\Services\Tenancy;

use App\Models\Tenancy\TenantSetting;
use App\Support\Tenancy\TenantCache;
use App\Support\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Read/write tenant_settings for the tenant in context. Reads are cached per tenant
 * (TenantCache); writes invalidate that tenant's key after commit.
 */
class TenantSettingsService
{
    private const CACHE_KEY = 'settings:v1';

    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantCache $cache,
    ) {}

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        $this->context->tenantOrFail('read tenant settings');

        return $this->cache->remember(self::CACHE_KEY, now()->addHour(), fn (): array => TenantSetting::query()
            ->pluck('setting_value', 'setting_key')
            ->all());
    }

    public function set(string $key, mixed $value): void
    {
        $this->context->tenantOrFail('write tenant settings');
        $cacheKey = $this->cache->key(self::CACHE_KEY);

        DB::transaction(function () use ($key, $value, $cacheKey): void {
            TenantSetting::query()->updateOrCreate(['setting_key' => $key], ['setting_value' => $value]);
            DB::afterCommit(fn () => Cache::forget($cacheKey));
        });
    }
}
