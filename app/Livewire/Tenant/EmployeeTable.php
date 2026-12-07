<?php

namespace App\Livewire\Tenant;

use App\Enums\Tenancy\MembershipStatus;
use App\Exceptions\Access\OwnershipProtected;
use App\Exceptions\Billing\QuotaExceeded;
use App\Exceptions\Billing\SubscriptionRestricted;
use App\Livewire\Concerns\TenantAware;
use App\Models\Tenancy\Branch;
use App\Models\Tenancy\TenantMembership;
use App\Services\Access\EmployeeService;
use App\Services\Access\TenantAccessService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Restaurant employee list (SRS §03): search, status and branch filters, and inline
 * deactivate/reactivate. Members limited to selected branches see only employees whose
 * branches overlap theirs. Every action re-authorizes against the record (policy +
 * AccessAuthority) — the browser can send any membership id.
 */
class EmployeeTable extends Component
{
    use TenantAware, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $branch = '';

    public function mount(): void
    {
        $this->authorize('viewAny', TenantMembership::class);
    }

    public function updated(string $property): void
    {
        $this->validate([
            'search' => ['string', 'max:100'],
            'status' => ['nullable', Rule::enum(MembershipStatus::class)],
            'branch' => ['nullable', 'string', 'size:26'],
        ]);
        $this->resetPage();
    }

    public function deactivate(string $membership, EmployeeService $employees): void
    {
        $target = $this->find($membership);
        $this->authorize('deactivate', $target);

        try {
            $employees->deactivate($target, auth()->user());
            session()->now('status', __('Employee deactivated. Their access was revoked.'));
        } catch (OwnershipProtected $e) {
            session()->now('error', $e->getMessage());
        }
    }

    public function reactivate(string $membership, EmployeeService $employees): void
    {
        $target = $this->find($membership);
        $this->authorize('deactivate', $target);

        try {
            $employees->reactivate($target, auth()->user());
            session()->now('status', __('Employee reactivated.'));
        } catch (QuotaExceeded|SubscriptionRestricted $e) {
            session()->now('error', $e->getMessage());
        }
    }

    public function render(TenantAccessService $access): View
    {
        $this->authorize('viewAny', TenantMembership::class);

        $actor = $access->membershipFor(auth()->user(), $this->tenant());
        $scope = $actor !== null ? $access->branchIds($actor) : [];
        $search = trim(mb_substr($this->search, 0, 100));
        $status = MembershipStatus::tryFrom($this->status);
        $branch = $this->branch !== '' ? Branch::query()->where('public_id', $this->branch)->first() : null;

        $employees = TenantMembership::query()
            ->with(['user:id,name,email,status', 'profile', 'roles:id,name,code,is_system', 'branches:id,name'])
            ->when($scope !== null, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('id', $actor?->id)
                ->orWhereHas('branches', fn (Builder $b) => $b->whereIn('branches.id', $scope ?? []))))
            ->when($status, fn (Builder $q) => $q->where('status', $status->value))
            ->when($branch, fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('branch_scope', 'all')->orWhere('is_owner', true)
                ->orWhereHas('branches', fn (Builder $b) => $b->where('branches.id', $branch->id))))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn (Builder $w) => $w
                    ->whereHas('user', fn (Builder $u) => $u->where('name', 'like', $like)->orWhere('email', 'like', $like))
                    ->orWhereHas('profile', fn (Builder $p) => $p->where('employee_number', 'like', $like)->orWhere('job_title', 'like', $like)));
            })
            ->orderByDesc('is_owner')
            ->orderBy('status')
            ->orderBy('id')
            ->paginate(20);

        return view('livewire.tenant.employee-table', [
            'employees' => $employees,
            'statuses' => MembershipStatus::cases(),
            'branches' => Branch::query()->when($scope !== null, fn ($q) => $q->whereIn('id', $scope ?? []))->orderBy('name')->get(['id', 'public_id', 'name']),
            'actorId' => $actor?->id,
        ]);
    }

    private function find(string $publicId): TenantMembership
    {
        return TenantMembership::query()->where('public_id', $publicId)->firstOrFail();
    }
}
