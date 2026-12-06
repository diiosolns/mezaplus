<?php

namespace App\Support\Tenancy;

use App\Support\TenantContext;
use Closure;
use DateInterval;
use DateTimeInterface;
use Illuminate\Contracts\Cache\Repository;

/**
 * Cache access namespaced to the current tenant (keys tenant:{id}:{key}). Fails closed:
 * throws MissingTenantContext when no tenant is set, so one tenant's cached data can never
 * be read under another tenant's (or no) context. Works with the database cache store
 * (no Redis required).
 */
final class TenantCache
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Repository $cache,
    ) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function remember(string $key, DateTimeInterface|DateInterval|int|null $ttl, Closure $callback): mixed
    {
        return $this->cache->remember($this->context->cacheKey($key), $ttl, $callback);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->cache->get($this->context->cacheKey($key), $default);
    }

    public function put(string $key, mixed $value, DateTimeInterface|DateInterval|int|null $ttl = null): bool
    {
        return $this->cache->put($this->context->cacheKey($key), $value, $ttl);
    }

    public function forget(string $key): bool
    {
        return $this->cache->forget($this->context->cacheKey($key));
    }

    /** Full key for the current tenant, captured now (e.g. to invalidate after commit). */
    public function key(string $key): string
    {
        return $this->context->cacheKey($key);
    }
}
