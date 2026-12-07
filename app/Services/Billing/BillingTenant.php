<?php

namespace App\Services\Billing;

use App\Models\Tenancy\Tenant;
use App\Support\TenantContext;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Billing writes tenant-owned rows from three places: the restaurant workspace (context
 * already set), platform screens and scheduled jobs (no context). This runs the callback in
 * one transaction inside the right tenant context, keeping the current membership when the
 * context already is that tenant.
 */
final class BillingTenant
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public static function run(TenantContext $context, int $tenantId, Closure $callback): mixed
    {
        if ($context->id() === $tenantId) {
            return DB::transaction(fn () => $callback());
        }

        $tenant = Tenant::query()->findOrFail($tenantId);

        return $context->run($tenant, fn () => DB::transaction(fn () => $callback()));
    }
}
