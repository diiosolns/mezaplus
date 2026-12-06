<?php

namespace App\Livewire\Platform;

use App\Enums\Tenancy\TenantStatus;
use App\Models\Tenancy\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * SRS §10.3 platform TenantTable: search, status filter, pagination. Platform-wide by
 * design (tenants are not tenant-scoped); authorized on every request.
 */
class TenantTable extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    public function boot(): void
    {
        $this->authorize('platform.tenants.view');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->validateOnly('status', ['status' => ['nullable', Rule::enum(TenantStatus::class)]]);
        $this->resetPage();
    }

    public function render(): View
    {
        $status = TenantStatus::tryFrom($this->status);
        $search = trim(mb_substr($this->search, 0, 100));

        $tenants = Tenant::query()
            ->with(['owners.user:id,name,email'])
            ->withCount('branches')
            ->when($status, fn (Builder $q) => $q->where('status', $status->value))
            ->when($search !== '', function (Builder $q) use ($search): void {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $q->where(fn (Builder $w) => $w
                    ->where('name', 'like', $like)
                    ->orWhere('slug', 'like', $like)
                    ->orWhereHas('owners.user', fn (Builder $u) => $u->where('email', 'like', $like)));
            })
            ->latest('created_at')
            ->latest('id')
            ->paginate(15);

        return view('livewire.platform.tenant-table', [
            'tenants' => $tenants,
            'statuses' => TenantStatus::cases(),
        ]);
    }
}
