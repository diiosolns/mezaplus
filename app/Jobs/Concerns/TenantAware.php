<?php

namespace App\Jobs\Concerns;

use App\Jobs\Middleware\WithTenantContext;
use App\Support\TenantContext;

/**
 * For queued jobs that work on one tenant's data. Captures the tenant id when the job is
 * created (explicitly, or from the current context — failing if there is none) and
 * re-establishes that context when the job runs. Never relies on ambient state in the worker.
 */
trait TenantAware
{
    public int $tenantId;

    protected function captureTenant(?int $tenantId = null): void
    {
        $this->tenantId = $tenantId ?? app(TenantContext::class)->tenantOrFail('dispatch '.static::class)->id;
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new WithTenantContext($this->tenantId)];
    }
}
