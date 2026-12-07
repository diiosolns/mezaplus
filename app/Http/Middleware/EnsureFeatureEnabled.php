<?php

namespace App\Http\Middleware;

use App\Services\Billing\FeatureAccessService;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SRS §02 EnsureFeatureEnabled (alias `feature:code`): the restaurant's current plan must
 * include the feature (SRS §11.3 codes, e.g. feature:loyalty.enabled). 403 otherwise; the
 * navigation hides such items, so this only stops direct URLs.
 */
class EnsureFeatureEnabled
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly FeatureAccessService $features,
    ) {}

    public function handle(Request $request, Closure $next, string $feature): Response
    {
        abort_unless(
            $this->features->enabled($this->context->tenantOrFail('feature check'), $feature),
            403,
            __('Your plan does not include this feature.'),
        );

        return $next($request);
    }
}
