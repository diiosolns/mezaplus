<?php

namespace App\Support;

use App\Exceptions\Tenancy\MissingTenantContext;
use App\Models\Tenancy\Tenant;
use App\Models\Tenancy\TenantMembership;
use Closure;

/**
 * The tenant (restaurant) the current unit of work acts for (SRS §02 TenantContext).
 *
 * Registered as a scoped binding: a fresh instance per HTTP request and per queued job,
 * and additionally cleared before and after every job (AppServiceProvider) so long-lived
 * workers never carry one tenant's context into the next job. Context is only ever set
 * explicitly: by the ResolveTenant middleware, by TenantAware Livewire hydration, by the
 * WithTenantContext job middleware, or by run() for console/service work.
 */
final class TenantContext
{
    private ?Tenant $tenant = null;

    private ?TenantMembership $membership = null;

    private ?string $source = null;

    /** @var list<string>|null */
    private ?array $permissions = null;

    public function set(Tenant $tenant, ?TenantMembership $membership = null, string $source = 'explicit'): void
    {
        if ($membership !== null && $membership->tenant_id !== $tenant->id) {
            throw new \LogicException('Membership does not belong to the tenant being set.');
        }

        $this->tenant = $tenant;
        $this->membership = $membership;
        $this->source = $source;
        $this->permissions = null;
    }

    public function setMembership(TenantMembership $membership): void
    {
        $this->set($this->tenantOrFail(), $membership, (string) $this->source);
    }

    public function clear(): void
    {
        $this->tenant = null;
        $this->membership = null;
        $this->source = null;
        $this->permissions = null;
    }

    public function has(): bool
    {
        return $this->tenant !== null;
    }

    public function tenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function tenantOrFail(string $operation = 'tenant operation'): Tenant
    {
        return $this->tenant ?? throw MissingTenantContext::forOperation($operation);
    }

    public function id(): ?int
    {
        return $this->tenant?->id;
    }

    public function membership(): ?TenantMembership
    {
        return $this->membership;
    }

    public function source(): ?string
    {
        return $this->source;
    }

    /**
     * Memoised permission codes of the current membership (request-local).
     *
     * @param  Closure(): list<string>  $resolver
     * @return list<string>
     */
    public function rememberPermissions(Closure $resolver): array
    {
        return $this->permissions ??= $resolver();
    }

    /**
     * Run a callback with an explicit tenant context and restore the previous one after,
     * even when the callback throws.
     *
     * @template T
     *
     * @param  Closure(Tenant): T  $callback
     * @return T
     */
    public function run(Tenant $tenant, Closure $callback, ?TenantMembership $membership = null): mixed
    {
        $previous = [$this->tenant, $this->membership, $this->source, $this->permissions];

        $this->set($tenant, $membership, 'run');

        try {
            return $callback($tenant);
        } finally {
            [$this->tenant, $this->membership, $this->source, $this->permissions] = $previous;
        }
    }

    /** Cache key namespaced to the current tenant: tenant:{id}:{key}. */
    public function cacheKey(string $key): string
    {
        return 'tenant:'.$this->tenantOrFail('tenant cache key')->id.':'.$key;
    }
}
