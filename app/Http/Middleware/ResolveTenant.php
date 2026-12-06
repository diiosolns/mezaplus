<?php

namespace App\Http\Middleware;

use App\Models\Tenancy\Tenant;
use App\Services\Tenancy\TenantResolver;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SRS §02 ResolveTenant (alias tenant.resolve): resolves {tenant} (the management slug)
 * and establishes tenant context. Runs before SubstituteBindings (middleware priority) so
 * every other route model is bound inside this tenant's scope; a record of another
 * tenant therefore resolves to 404.
 */
class ResolveTenant
{
    public function __construct(
        private readonly TenantResolver $resolver,
        private readonly TenantContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $parameter = $route?->parameter('tenant');

        $tenant = match (true) {
            $parameter instanceof Tenant => $parameter,
            is_string($parameter) => $this->resolver->findBySlug($parameter),
            default => null,
        };

        abort_if($tenant === null, 404);

        $this->context->set($tenant, null, 'management_slug');
        $route->setParameter('tenant', $tenant);

        return $next($request);
    }
}
