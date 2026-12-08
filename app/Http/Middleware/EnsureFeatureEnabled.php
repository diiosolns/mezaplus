<?php

namespace App\Http\Middleware;

use App\Services\Billing\FeatureAccessService;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SRS §02 EnsureFeatureEnabled (alias `feature:code`): the restaurant's current plan must
 * include the feature (SRS §11.3 codes, e.g. feature:campaigns.enabled). Several codes mean any
 * of them (feature:loyalty.points.enabled,loyalty.visits.enabled). 403 otherwise; the
 * navigation hides such items, so this only stops direct URLs.
 */
class EnsureFeatureEnabled
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly FeatureAccessService $features,
    ) {}

    public function handle(Request $request, Closure $next, string ...$features): Response
    {
        $tenant = $this->context->tenantOrFail('feature check');
        abort_unless(
            array_filter($features, fn (string $feature): bool => $this->features->enabled($tenant, $feature)) !== [],
            403,
            __('Your plan does not include this feature.'),
        );

        return $next($request);
    }
}
