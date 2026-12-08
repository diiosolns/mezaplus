<?php

namespace App\Livewire\Tenant\Customer;

use App\Enums\Customer\CustomerStatus;
use App\Livewire\Concerns\TenantAware;
use App\Models\Customer\Customer;
use App\Services\Customer\CustomerService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * SRS §10.3 CustomerTable (ADR-0019 §10): this restaurant's customers with search (exact phone
 * or email through the blind index, or the start of the name), a status filter, verified visit
 * counts and personal-offer consent. Contact details are masked unless the member may manage
 * customers. Erased customers are listed only when filtered for.
 */
class CustomerTable extends Component
{
    use TenantAware, WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Customer::class);
    }

    public function updated(string $property): void
    {
        $this->validate([
            'search' => ['string', 'max:254'],
            'status' => ['nullable', Rule::enum(CustomerStatus::class)],
        ]);
        $this->resetPage();
    }

    public function render(CustomerService $customers): View
    {
        $this->authorize('viewAny', Customer::class);
        $status = CustomerStatus::tryFrom($this->status);

        $list = $customers->search($this->search)
            ->when($status !== null, fn ($q) => $q->where('status', $status->value), fn ($q) => $q->where('status', '!=', CustomerStatus::Erased->value))
            ->addSelect(['visit_count' => DB::table('customer_visits')->selectRaw('count(*)')
                ->whereColumn('customer_visits.customer_id', 'customers.id')->where('customer_visits.status', 'recorded')])
            ->addSelect(['marketing' => DB::table('customer_consents')->selectRaw('count(*)')
                ->whereColumn('customer_consents.customer_id', 'customers.id')->where('consent_type', 'marketing')->whereNull('revoked_at')])
            ->orderByDesc('registered_at')->orderByDesc('id')
            ->paginate(25);

        return view('livewire.tenant.customer.customer-table', [
            'customers' => $list,
            'statuses' => CustomerStatus::cases(),
            'fullContact' => auth()->user()->can('viewContact', new Customer),
        ]);
    }
}
