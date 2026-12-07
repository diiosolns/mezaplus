<?php

namespace App\Http\Middleware;

use App\Enums\Billing\SubscriptionStatus;
use App\Services\Access\TenantAccessService;
use App\Services\Billing\SubscriptionService;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * SRS §02 EnsureSubscriptionActive (alias subscription.active, ADR-0014 decision 4).
 *
 * Trial, active and grace subscriptions pass. A restricted (or missing) subscription sends
 * the member to the subscription page (or the dashboard when they cannot see billing) with
 * an explanation; Livewire/JSON requests get 403. Routes needed to recover — dashboard,
 * subscription, invoices, payment notices, and deactivating employees/branches to get
 * under limits — are registered without this middleware. Data is never deleted.
 */
class EnsureSubscriptionActive
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly SubscriptionService $subscriptions,
        private readonly TenantAccessService $access,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->context->tenantOrFail('subscription check');

        if ($this->subscriptions->statusOf($tenant) !== SubscriptionStatus::Restricted) {
            return $next($request);
        }

        abort_if($request->hasHeader('X-Livewire') || $request->expectsJson(), 403, __('Your subscription has ended. Renew it to continue.'));

        $route = $this->access->can($request->user(), 'subscription.view')
            ? 'tenant.subscription.show'
            : 'tenant.dashboard';

        return redirect()->route($route, ['tenant' => $tenant->slug])
            ->with('error', __('Your subscription has ended. Renew it to continue using this part of MezaPlus. Your data is kept safe.'));
    }
}
