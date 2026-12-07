<?php

namespace App\Http\Middleware;

use App\Services\Access\TenantAccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SRS §02 EnsurePermission (alias `tenant.permission:code[,code…]`): the member must hold
 * EVERY listed restaurant permission (module.action) in the tenant in context. Runs after
 * tenant.membership; fails closed (403) for unknown or platform codes.
 */
class EnsurePermission
{
    public function __construct(private readonly TenantAccessService $access) {}

    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        abort_if($permissions === [], 403);

        foreach ($permissions as $permission) {
            abort_unless($this->access->can($request->user(), $permission), 403);
        }

        return $next($request);
    }
}
