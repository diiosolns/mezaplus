<?php

namespace App\Http\Middleware;

use App\Services\Access\TenantAccessService;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SRS §02 EnsureTenantMembership (alias tenant.membership): the signed-in user must hold an
 * active membership of the tenant in context. Non-members — including platform
 * administrators, who never inherit restaurant access — get 404 so a restaurant's
 * existence and status are not disclosed.
 */
class EnsureTenantMembership
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantAccessService $access,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $tenant = $this->context->tenantOrFail('membership check');

        $membership = $user !== null ? $this->access->activeMembership($user, $tenant) : null;

        abort_if($membership === null, 404);

        $this->context->setMembership($membership);

        if ($request->hasSession()) {
            $request->session()->put((string) config('tenancy.session_key'), $tenant->slug);
        }

        return $next($request);
    }
}
