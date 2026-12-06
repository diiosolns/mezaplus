<?php

namespace App\Http\Middleware;

use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SRS §02 EnsureTenantActive (alias tenant.active): only active restaurants can be used.
 *
 * `tenant.active:setup` additionally lets the OWNER of a pending restaurant in, so they can
 * prepare it while awaiting approval (ADR-0012). Suspended and archived restaurants are
 * blocked for everyone with an explanatory 403 page. Runs after tenant.membership, so
 * non-members never learn the status.
 */
class EnsureTenantActive
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next, string $mode = 'workspace'): Response
    {
        $tenant = $this->context->tenantOrFail('status check');
        $membership = $this->context->membership();

        $allowed = $tenant->status->allowsWorkspace()
            || ($mode === 'setup' && $tenant->status->allowsSetup() && $membership?->is_owner === true);

        if (! $allowed) {
            return response()->view('tenant.unavailable', ['tenant' => $tenant], 403);
        }

        return $next($request);
    }
}
