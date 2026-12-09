<?php

namespace App\Models\Concerns;

use App\Exceptions\Tenancy\MissingTenantContext;
use App\Exceptions\Tenancy\TenantMismatch;
use App\Models\Scopes\TenantScope;
use App\Models\Tenancy\Tenant;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tenant-owned model (SRS §02 data boundary):
 *  - every query is scoped to the current tenant (fail closed without context);
 *  - tenant_id is filled from the context on create and must match it;
 *  - tenant_id can never change after creation.
 *
 * @property int $tenant_id
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantScope);

        static::creating(function (self $model): void {
            $contextId = app(TenantContext::class)->id();

            if ($contextId === null) {
                throw MissingTenantContext::forOperation('create '.class_basename($model));
            }

            $model->tenant_id ??= $contextId;

            if ((int) $model->tenant_id !== $contextId) {
                throw TenantMismatch::forModel(class_basename($model), $contextId, (int) $model->tenant_id);
            }
        });

        static::updating(function (self $model): void {
            if ($model->isDirty('tenant_id')) {
                throw TenantMismatch::immutable(class_basename($model));
            }
        });
    }

    /**
     * Explicit, reviewed opt-out of the tenant scope for platform-wide reads.
     *
     * @return Builder<static>
     */
    public static function acrossTenants(): Builder
    {
        return static::query()->withoutGlobalScope(TenantScope::class);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
