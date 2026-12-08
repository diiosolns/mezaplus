<?php

namespace App\Http\Controllers\Platform;

use App\Enums\Tenancy\TenantStatus;
use App\Exceptions\Billing\BillingRuleViolation;
use App\Exceptions\Tenancy\OwnerEmailTaken;
use App\Exceptions\Tenancy\SlugUnavailable;
use App\Http\Controllers\Controller;
use App\Http\Requests\Platform\StoreTenantRequest;
use App\Models\Audit\ActivityLog;
use App\Models\Billing\SubscriptionPlan;
use App\Models\Tenancy\Tenant;
use App\Services\Audit\AuditService;
use App\Services\Tenancy\TenantRegistrationService;
use App\Support\Locales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** SRS §09.1 platform.tenants.* (index, create, store, show). */
class TenantController extends Controller
{
    public function index(): View
    {
        Gate::authorize('platform.tenants.view');

        return view('platform.tenants.index');
    }

    public function create(): View
    {
        Gate::authorize('platform.tenants.create');

        return view('platform.tenants.create', [
            'businessTypes' => (array) config('tenancy.business_types'),
            'locales' => Locales::supported(),
            'plans' => SubscriptionPlan::query()->available()->with('prices')->get(),
        ]);
    }

    public function store(StoreTenantRequest $request, TenantRegistrationService $registration): RedirectResponse
    {
        try {
            $result = $registration->register($request->toData(), $request->user());
        } catch (SlugUnavailable) {
            throw ValidationException::withMessages(['slug' => __('This address is already taken. Please choose another.')]);
        } catch (OwnerEmailTaken) {
            throw ValidationException::withMessages(['owner_email' => __('An account with this email already exists.')]);
        } catch (BillingRuleViolation $e) {
            throw ValidationException::withMessages(['plan' => $e->getMessage()]);
        }

        return redirect()->route('platform.tenants.show', ['tenant' => $result->tenant->public_id])
            ->with('status', $result->ownerCreated
                ? __('Restaurant created. The owner has been sent a link to set their password.')
                : __('Restaurant created.'));
    }

    public function show(Tenant $tenant): View
    {
        Gate::authorize('platform.tenants.view');
        // Support access (ADR-0021 §16): a platform view of a restaurant is recorded in that
        // restaurant's own audit log.
        app(AuditService::class)->record('support.tenant_viewed', $tenant, ['by' => 'platform'], tenantId: $tenant->id);

        $tenant->loadCount(['branches', 'menus', 'memberships']);

        return view('platform.tenants.show', [
            'tenant' => $tenant,
            'owners' => $tenant->owners()->with('user')->get(),
            'subscription' => $tenant->subscription()->with('plan')->first(),
            'transitions' => $tenant->status->allowedTransitions(),
            'activity' => ActivityLog::query()
                ->where('tenant_id', $tenant->id)
                ->latest('occurred_at')->latest('id')
                ->limit(20)
                ->get(),
            'canChangeStatus' => Gate::allows('platform.tenants.status'),
            'requiresReason' => [TenantStatus::Suspended, TenantStatus::Archived],
        ]);
    }
}
