<?php

namespace App\Exceptions\Tenancy;

use LogicException;

/** A tenant-owned record does not belong to the tenant in the current context. */
final class TenantMismatch extends LogicException
{
    public static function forModel(string $model, ?int $expected, ?int $actual): self
    {
        return new self("{$model} belongs to tenant {$actual}, but the current tenant is {$expected}.");
    }

    public static function immutable(string $model): self
    {
        return new self("{$model}.tenant_id cannot be changed.");
    }
}
