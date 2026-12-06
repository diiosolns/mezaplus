<?php

namespace App\Exceptions\Tenancy;

use LogicException;

/** Tenant-owned data was written or a tenant-only facility used without tenant context. */
final class MissingTenantContext extends LogicException
{
    public static function forOperation(string $operation): self
    {
        return new self("No tenant context is set for: {$operation}. Establish it explicitly (TenantContext::run).");
    }
}
