<?php

namespace App\Jobs\Middleware;

use App\Models\Tenancy\Tenant;
use App\Support\TenantContext;
use Closure;

/**
 * Job middleware: runs a tenant job inside its tenant's context and clears it afterwards.
 * The job must carry the tenant id explicitly (TenantAware trait). If the tenant no longer
 * exists the job is deleted rather than run without context.
 */
final class WithTenantContext
{
    public function __construct(private readonly int $tenantId) {}

    public function handle(object $job, Closure $next): mixed
    {
        $tenant = Tenant::query()->find($this->tenantId);

        if ($tenant === null) {
            if (method_exists($job, 'delete')) {
                $job->delete();
            }

            return null;
        }

        return app(TenantContext::class)->run($tenant, fn () => $next($job));
    }
}
