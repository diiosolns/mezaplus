<?php

namespace App\Http\Controllers\Tenant\Customer;

use App\Enums\Customer\ConsentType;
use App\Exceptions\Customer\CustomerRejected;
use App\Http\Controllers\Controller;
use App\Models\Campaign\Coupon;
use App\Models\Customer\Customer;
use App\Models\Customer\CustomerConsent;
use App\Models\Customer\CustomerVisit;
use App\Models\Loyalty\LoyaltyAccount;
use App\Models\Tenancy\Tenant;
use App\Services\Access\TenantAccessService;
use App\Services\Customer\CustomerPrivacyService;
use App\Services\Customer\CustomerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Workspace customers (SRS §09.2 customers.index, ADR-0019 §8, §10): the list (Livewire
 * CustomerTable), a customer's details, visits, consents and vouchers, and the staff actions:
 * edit name and birthday, block or unblock, erase (customers.manage), download data
 * (customers.export). Contact details are masked unless the member may manage customers.
 * Outside subscription.active on purpose: data rights (export, erasure) must stay possible
 * while the subscription is restricted. Visit lists show only the member's branches.
 */
class CustomerController extends Controller
{
    public function __construct(
        private readonly CustomerService $customers,
        private readonly CustomerPrivacyService $privacy,
        private readonly TenantAccessService $access,
    ) {}

    public function index(Tenant $tenant): View
    {
        Gate::authorize('viewAny', Customer::class);

        return view('tenant.customers.index', ['tenant' => $tenant]);
    }

    public function show(Request $request, Tenant $tenant, Customer $customer): View
    {
        Gate::authorize('view', $customer);
        $branchIds = $this->branchIds($request, $tenant);

        return view('tenant.customers.show', [
            'tenant' => $tenant,
            'customer' => $customer,
            'fullContact' => Gate::allows('viewContact', $customer),
            'canManage' => Gate::allows('update', $customer),
            'canExport' => Gate::allows('export', $customer),
            'consents' => CustomerConsent::query()->where('customer_id', $customer->id)->orderByDesc('granted_at')->get(),
            'marketing' => CustomerConsent::query()->where('customer_id', $customer->id)->where('consent_type', ConsentType::Marketing->value)->whereNull('revoked_at')->exists(),
            'visits' => CustomerVisit::query()->where('customer_id', $customer->id)->with(['branch', 'verifier'])
                ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds ?: [0]))
                ->latest('visited_at')->paginate(15)->withQueryString(),
            'visitCount' => CustomerVisit::query()->where('customer_id', $customer->id)->where('status', 'recorded')->count(),
            'vouchers' => Coupon::query()->where('customer_id', $customer->id)->with('campaign')->latest('claimed_at')->limit(20)->get(),
            'months' => collect(range(1, 12))->mapWithKeys(fn (int $m): array => [$m => now()->setDate(2024, $m, 1)->translatedFormat('F')])->all(),
            'reversalDays' => (int) config('customers.visits.reversal_days', 7),
            'loyaltyAccounts' => app(TenantAccessService::class)->can($request->user(), 'loyalty.view')
                ? LoyaltyAccount::query()->with('program')->where('customer_id', $customer->id)->latest('id')->get() : collect(),
        ]);
    }

    public function update(Request $request, Tenant $tenant, Customer $customer): RedirectResponse
    {
        Gate::authorize('update', $customer);
        try {
            $this->customers->staffUpdate($customer, $request->only(['name', 'birth_month', 'birth_day']), $request->user());
        } catch (CustomerRejected $e) {
            return back()->withErrors([$e->field ?? 'name' => $e->getMessage()])->withInput();
        }

        return back()->with('status', __('Customer saved.'));
    }

    public function block(Request $request, Tenant $tenant, Customer $customer): RedirectResponse
    {
        return $this->setBlocked($request, $customer, true);
    }

    public function unblock(Request $request, Tenant $tenant, Customer $customer): RedirectResponse
    {
        return $this->setBlocked($request, $customer, false);
    }

    public function erase(Request $request, Tenant $tenant, Customer $customer): RedirectResponse
    {
        Gate::authorize('update', $customer);
        if (! $request->boolean('confirm')) {
            return back()->withErrors(['confirm' => __('Tick the box to confirm the erasure.')]);
        }
        try {
            $this->privacy->erase($customer, CustomerPrivacyService::BY_STAFF, $request->user());
        } catch (CustomerRejected $e) {
            return back()->withErrors(['confirm' => $e->getMessage()]);
        }

        return back()->with('status', __('The customer\'s personal details have been erased.'));
    }

    public function export(Request $request, Tenant $tenant, Customer $customer): Response
    {
        Gate::authorize('export', $customer);
        $data = $this->privacy->export($customer, $request->user());

        return response()->json($data, 200, [
            'Content-Disposition' => 'attachment; filename="customer-'.$customer->public_id.'.json"',
            'Cache-Control' => 'no-store',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function setBlocked(Request $request, Customer $customer, bool $blocked): RedirectResponse
    {
        Gate::authorize('update', $customer);
        try {
            $this->customers->setBlocked($customer, $blocked, $request->user());
        } catch (CustomerRejected $e) {
            return back()->withErrors(['status' => $e->getMessage()]);
        }

        return back()->with('status', $blocked ? __('Customer blocked and signed out.') : __('Customer unblocked.'));
    }

    /** @return list<int>|null */
    private function branchIds(Request $request, Tenant $tenant): ?array
    {
        $membership = $this->access->membershipFor($request->user(), $tenant);

        return $membership !== null ? $this->access->branchIds($membership) : [];
    }
}
