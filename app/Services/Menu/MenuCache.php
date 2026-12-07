<?php

namespace App\Services\Menu;

use Closure;
use DateTimeInterface;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Str;

/**
 * Tenant-, branch- and locale-aware menu cache (SRS §10 events, ADR-0016). Every key holds
 * the restaurant's menu version; MenuPublished / MenuUpdated / MenuItemUpdated replace the
 * version after commit, so all cached menus of that restaurant are dropped at once (works on
 * the database cache store, which has no tags). Old entries simply expire.
 */
final class MenuCache
{
    public function __construct(private readonly Repository $cache) {}

    public function version(int $tenantId): string
    {
        return (string) $this->cache->rememberForever(self::versionKey($tenantId), fn (): string => (string) Str::ulid());
    }

    public function invalidate(int $tenantId): void
    {
        $this->cache->forever(self::versionKey($tenantId), (string) Str::ulid());
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function remember(int $tenantId, string $key, DateTimeInterface $expiresAt, Closure $callback): mixed
    {
        return $this->cache->remember($this->key($tenantId, $key), $expiresAt, $callback);
    }

    public function get(int $tenantId, string $key): mixed
    {
        return $this->cache->get($this->key($tenantId, $key));
    }

    public function put(int $tenantId, string $key, mixed $value, DateTimeInterface $expiresAt): void
    {
        $this->cache->put($this->key($tenantId, $key), $value, $expiresAt);
    }

    public function key(int $tenantId, string $key): string
    {
        return 'tenant:'.$tenantId.':menus:'.$this->version($tenantId).':'.$key;
    }

    private static function versionKey(int $tenantId): string
    {
        return 'tenant:'.$tenantId.':menus:version';
    }
}
