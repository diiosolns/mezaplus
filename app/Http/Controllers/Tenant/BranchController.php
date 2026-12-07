<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\Tenancy\BranchStatus;
use App\Exceptions\Access\BranchProtected;
use App\Exceptions\Billing\QuotaExceeded;
use App\Exceptions\Billing\SubscriptionRestricted;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreBranchRequest;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Services\Access\TenantAccessService;
use App\Services\Tenancy\BranchService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** SRS §09.2 tenant.branches.* — branch details and location; hours and tables have their own controllers. */
class BranchController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly BranchService $branches,
        private readonly TenantAccessService $access,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Branch::class);
        $membership = $this->access->membershipFor($request->user(), $this->context->tenantOrFail());
        $ids = $membership !== null ? $this->access->branchIds($membership) : [];

        return view('tenant.branches.index', [
            'tenant' => $this->context->tenantOrFail(),
            'branches' => Branch::query()
                ->when($ids !== null, fn ($q) => $q->whereIn('id', $ids ?? []))
                ->withCount(['memberships', 'tables'])
                ->orderByDesc('is_primary')->orderBy('name')->get(),
            'limited' => $ids !== null,
            'canCreate' => Gate::allows('create', Branch::class),
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Branch::class);

        return view('tenant.branches.form', ['tenant' => $this->context->tenantOrFail(), 'branch' => null]);
    }

    public function store(StoreBranchRequest $request): RedirectResponse
    {
        try {
            $this->branches->create($request->validated(), $request->user());
        } catch (QuotaExceeded|SubscriptionRestricted $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('tenant.branches.index', $this->context->tenantOrFail())->with('status', __('Branch created.'));
    }

    public function edit(Tenant $tenant, Branch $branch): View
    {
        Gate::authorize('update', $branch);

        return view('tenant.branches.form', [
            'tenant' => $this->context->tenantOrFail(),
            'branch' => $branch,
            'canDelete' => Gate::allows('delete', $branch),
            'canMakePrimary' => Gate::allows('makePrimary', $branch),
        ]);
    }

    public function update(StoreBranchRequest $request, Tenant $tenant, Branch $branch): RedirectResponse
    {
        $this->branches->update($branch, $request->validated(), $request->user());

        return redirect()->route('tenant.branches.index', $this->context->tenantOrFail())->with('status', __('Branch updated.'));
    }

    public function updateStatus(Request $request, Tenant $tenant, Branch $branch): RedirectResponse
    {
        Gate::authorize('update', $branch);
        $status = BranchStatus::from($request->validate(['status' => ['required', Rule::enum(BranchStatus::class)]])['status']);

        try {
            $this->branches->setStatus($branch, $status, $request->user());
        } catch (BranchProtected|QuotaExceeded|SubscriptionRestricted $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', __('Branch status updated.'));
    }

    public function makePrimary(Request $request, Tenant $tenant, Branch $branch): RedirectResponse
    {
        Gate::authorize('makePrimary', $branch);

        try {
            $this->branches->makePrimary($branch, $request->user());
        } catch (BranchProtected $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', __('Primary branch changed.'));
    }

    public function destroy(Request $request, Tenant $tenant, Branch $branch): RedirectResponse
    {
        Gate::authorize('delete', $branch);

        try {
            $this->branches->delete($branch, $request->user());
        } catch (BranchProtected $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('tenant.branches.index', $this->context->tenantOrFail())->with('status', __('Branch deleted.'));
    }
}
