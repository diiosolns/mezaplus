<?php

namespace App\Http\Controllers\Tenant;

use App\Enums\Access\BranchScope;
use App\Exceptions\Access\AlreadyMember;
use App\Exceptions\Access\OwnershipProtected;
use App\Exceptions\Billing\QuotaExceeded;
use App\Exceptions\Billing\SubscriptionRestricted;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tenant\StoreEmployeeRequest;
use App\Http\Requests\Tenant\TransferOwnershipRequest;
use App\Http\Requests\Tenant\UpdateEmployeeAccessRequest;
use App\Http\Requests\Tenant\UpdateEmployeeDetailsRequest;
use App\Models\Audit\ActivityLog;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\Tenant;
use App\Models\Tenancy\TenantMembership;
use App\Services\Access\AccessAuthority;
use App\Services\Access\EmployeeService;
use App\Services\Access\TenantAccessService;
use App\Support\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * SRS §09.2 tenant.employees.* — thin: authorize (policy + route permission), validate
 * (form request), delegate to EmployeeService. Lists and inline actions are Livewire
 * (EmployeeTable, InvitationTable).
 */
class EmployeeController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly EmployeeService $employees,
        private readonly AccessAuthority $authority,
        private readonly TenantAccessService $access,
    ) {}

    public function index(): View
    {
        Gate::authorize('viewAny', TenantMembership::class);

        return view('tenant.employees.index', ['tenant' => $this->context->tenantOrFail()]);
    }

    public function create(Request $request): View
    {
        Gate::authorize('create', TenantMembership::class);

        return view('tenant.employees.create', $this->accessFormData($request) + ['tenant' => $this->context->tenantOrFail()]);
    }

    public function store(StoreEmployeeRequest $request): RedirectResponse
    {
        $tenant = $this->context->tenantOrFail();

        try {
            if ($request->validated('method') === 'add') {
                $result = $this->employees->add($request->toData(), $request->user());

                return redirect()->route('tenant.employees.show', ['tenant' => $tenant, 'membership' => $result['membership']])
                    ->with('status', $result['created']
                        ? __('Employee added. They have been emailed a link to set their password.')
                        : __('Employee added. They have been notified by email.'));
            }

            $this->employees->invite($request->toData(), $request->user());
        } catch (AlreadyMember $e) {
            throw ValidationException::withMessages(['email' => $e->getMessage()]);
        } catch (QuotaExceeded|SubscriptionRestricted $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->route('tenant.employees.index', $tenant)
            ->with('status', __('Invitation sent to :email.', ['email' => $request->validated('email')]));
    }

    public function show(Request $request, Tenant $tenant, TenantMembership $membership): View
    {
        Gate::authorize('view', $membership);

        $membership->load(['user', 'profile', 'roles', 'branches']);

        return view('tenant.employees.show', $this->accessFormData($request) + [
            'tenant' => $this->context->tenantOrFail(),
            'membership' => $membership,
            'canUpdate' => Gate::allows('update', $membership),
            'canDeactivate' => Gate::allows('deactivate', $membership),
            'canTransfer' => Gate::allows('transferOwnershipTo', $membership),
            'activity' => ActivityLog::query()
                ->where('tenant_id', $this->context->id())
                ->where('subject_type', 'tenant_memberships')
                ->where('subject_id', $membership->id)
                ->latest('occurred_at')->latest('id')->limit(15)->get(),
        ]);
    }

    public function updateAccess(UpdateEmployeeAccessRequest $request, Tenant $tenant, TenantMembership $membership): RedirectResponse
    {
        $this->guarded(fn () => $this->employees->updateAccess($membership, $request->toAccess(), $request->user()), 'roles');

        return back()->with('status', __('Access updated.'));
    }

    public function updateDetails(UpdateEmployeeDetailsRequest $request, Tenant $tenant, TenantMembership $membership): RedirectResponse
    {
        $this->guarded(fn () => $this->employees->updateDetails($membership, $request->toData(), $request->user()), 'employee_number');

        return back()->with('status', __('Details updated.'));
    }

    public function updateStatus(Request $request, Tenant $tenant, TenantMembership $membership): RedirectResponse
    {
        Gate::authorize('deactivate', $membership);
        $validated = $request->validate([
            'status' => ['required', 'in:active,inactive'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $this->guarded(fn () => $validated['status'] === 'inactive'
            ? $this->employees->deactivate($membership, $request->user(), $validated['reason'] ?? null)
            : $this->employees->reactivate($membership, $request->user()), 'status');

        return back()->with('status', $validated['status'] === 'inactive' ? __('Employee deactivated. Their access was revoked.') : __('Employee reactivated.'));
    }

    public function transferOwnership(TransferOwnershipRequest $request, Tenant $tenant, TenantMembership $membership): RedirectResponse
    {
        $this->guarded(fn () => $this->employees->transferOwnership($membership, $request->user(), (string) $request->validated('password')), 'password');

        return redirect()->route('tenant.employees.index', $this->context->tenantOrFail())
            ->with('status', __('Ownership transferred to :name. You are now a manager of this restaurant.', ['name' => $membership->user->name]));
    }

    /** Roles and branches the current member may hand out (forms show only these). */
    private function accessFormData(Request $request): array
    {
        $actor = $this->access->membershipFor($request->user(), $this->context->tenantOrFail());
        $branchIds = $actor !== null ? $this->access->branchIds($actor) : [];

        return [
            'assignableRoles' => $actor !== null ? $this->authority->assignableRoles($actor) : collect(),
            'assignableBranches' => Branch::query()
                ->when($branchIds !== null, fn ($q) => $q->whereIn('id', $branchIds ?? []))
                ->orderByDesc('is_primary')->orderBy('name')->get(),
            'canAssignAllBranches' => $branchIds === null,
            'branchScopes' => BranchScope::cases(),
        ];
    }

    private function guarded(callable $action, string $field): void
    {
        try {
            $action();
        } catch (OwnershipProtected|AlreadyMember|QuotaExceeded|SubscriptionRestricted $e) {
            throw ValidationException::withMessages([$field => $e->getMessage()]);
        }
    }
}
