<?php

namespace App\Http\Middleware;

use App\Models\Tenancy\Branch;
use App\Services\Access\TenantAccessService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SRS §02 EnsureBranchAccess (alias `tenant.branch[:parameter]`, default parameter
 * `branch`): the route's branch (already resolved inside the tenant scope) must be within
 * the member's branch scope. A route without that branch parameter is refused (fail
 * closed). Out-of-scope branches get 403.
 */
class EnsureBranchAccess
{
    public function __construct(private readonly TenantAccessService $access) {}

    public function handle(Request $request, Closure $next, string $parameter = 'branch'): Response
    {
        $branch = $request->route($parameter);

        abort_unless($branch instanceof Branch, 403);
        abort_unless($this->access->canAccessBranch($request->user(), $branch), 403);

        return $next($request);
    }
}
