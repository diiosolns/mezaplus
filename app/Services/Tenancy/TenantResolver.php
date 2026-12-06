<?php

namespace App\Services\Tenancy;

use App\Enums\Tenancy\TenantStatus;
use App\Models\Tenancy\Tenant;
use App\Support\Tenancy\TenantSlug;

/**
 * SRS §10 TenantResolver: finds the tenant for a management slug (/app/{tenant}) or a
 * public slug (/r/{tenant}, Phase 07). QR token resolution is added in Phase 07.
 * Malformed slugs never reach the database.
 */
class TenantResolver
{
    public function findBySlug(string $slug): ?Tenant
    {
        $slug = TenantSlug::normalise($slug);

        if (! TenantSlug::isWellFormed($slug)) {
            return null;
        }

        return Tenant::query()->where('slug', $slug)->first();
    }

    /** Public portal: only active restaurants are visible to customers. */
    public function findPublic(string $slug): ?Tenant
    {
        $tenant = $this->findBySlug($slug);

        return $tenant?->status === TenantStatus::Active ? $tenant : null;
    }

    public function findByPublicId(string $publicId): ?Tenant
    {
        return Tenant::query()->where('public_id', $publicId)->first();
    }
}
