<?php

namespace App\Http\Controllers\Tenant\Customer;

use App\Exceptions\Customer\CustomerRejected;
use App\Http\Controllers\Controller;
use App\Models\Customer\CustomerVisit;
use App\Models\Tenancy\Tenant;
use App\Services\Access\TenantAccessService;
use App\Services\Customer\CustomerVisitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Workspace visits (ADR-0019 §11): the Record visit screen (Livewire VisitRecorder) with the
 * recent visits of the member's branches, and reversal by customers.manage within
 * `customers.visits.reversal_days`. Recording is in CustomerVisitService, which checks the
 * permission at the branch again.
 */
class VisitController extends Controller
{
    public function __construct(
        private readonly CustomerVisitService $visits,
        private readonly TenantAccessService $access,
    ) {}

    public function index(Request $request, Tenant $tenant): View
    {
        $membership = $this->access->membershipFor($request->user(), $tenant);
        $branchIds = $membership !== null ? $this->access->branchIds($membership) : [];

        return view('tenant.visits.index', [
            'tenant' => $tenant,
            'visits' => CustomerVisit::query()->with(['customer', 'branch', 'verifier'])
                ->when($branchIds !== null, fn ($q) => $q->whereIn('branch_id', $branchIds ?: [0]))
                ->latest('visited_at')->paginate(20)->withQueryString(),
            'canReverse' => $this->access->can($request->user(), 'customers.manage', $tenant),
            'canViewCustomers' => $this->access->can($request->user(), 'customers.view', $tenant),
            'reversalDays' => (int) config('customers.visits.reversal_days', 7),
        ]);
    }

    public function reverse(Request $request, Tenant $tenant, CustomerVisit $visit): RedirectResponse
    {
        try {
            $this->visits->reverse($visit, (string) $request->input('reason'), $request->user());
        } catch (CustomerRejected $e) {
            return back()->withErrors(['reason' => $e->getMessage()])->withInput();
        }

        return back()->with('status', __('The visit has been reversed.'));
    }
}
