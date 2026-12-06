<?php

namespace App\Livewire\Concerns;

use App\Models\Tenancy\Tenant;
use App\Services\Access\TenantAccessService;
use App\Support\TenantContext;
use Livewire\Attributes\Locked;

/**
 * Tenant context for Livewire components (SRS §02 "Livewire actions").
 *
 * The tenant is captured on mount into a locked property (the browser cannot change it).
 * On every subsequent request (hydrate) the component re-establishes context itself:
 *  - if the persistent route middleware already set a context, it must be the same tenant;
 *  - otherwise the tenant is reloaded and the user's active membership re-checked.
 * The tenant must still be usable (active, or pending for its owner). Anything else is a 403.
 */
trait TenantAware
{
    #[Locked]
    public string $tenantPublicId = '';

    public function mountTenantAware(): void
    {
        $this->tenantPublicId = app(TenantContext::class)->tenantOrFail(static::class)->public_id;
    }

    public function hydrateTenantAware(): void
    {
        $context = app(TenantContext::class);

        if ($context->has()) {
            abort_unless($context->tenant()?->public_id === $this->tenantPublicId, 403);
        }

        $user = auth()->user();
        $tenant = $context->tenant() ?? Tenant::query()->where('public_id', $this->tenantPublicId)->first();
        abort_if($tenant === null || $user === null, 403);

        $membership = $context->membership();
        if ($membership === null || $membership->user_id !== $user->id) {
            $membership = app(TenantAccessService::class)->activeMembership($user, $tenant);
        }
        abort_if($membership === null || ! $membership->isActive(), 403);

        $usable = $tenant->status->allowsWorkspace() || ($tenant->status->allowsSetup() && $membership->is_owner);
        abort_unless($usable, 403);

        $context->set($tenant, $membership, 'livewire');
    }

    protected function tenant(): Tenant
    {
        return app(TenantContext::class)->tenantOrFail(static::class);
    }
}
