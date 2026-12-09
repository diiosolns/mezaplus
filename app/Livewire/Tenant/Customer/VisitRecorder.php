<?php

namespace App\Livewire\Tenant\Customer;

use App\Exceptions\Customer\CustomerRejected;
use App\Livewire\Concerns\TenantAware;
use App\Models\Customer\Customer;
use App\Models\Customer\CustomerVisit;
use App\Models\Tenancy\Branch;
use App\Services\Access\TenantAccessService;
use App\Services\Customer\CustomerService;
use App\Services\Customer\CustomerVisitService;
use App\Services\Loyalty\LoyaltyEarningService;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Record a verified visit (ADR-0019 §11). Step 1 finds the customer: by the visit code shown on
 * their phone (anyone with visits.record) or, for members who may view customers, by exact phone
 * or email. Step 2 records the receipt and amount at a branch in the member's scope. Each found
 * customer gets a fresh idempotency key, so a double click never records twice; the receipt can
 * be used once per branch. Lookups are rate limited per member.
 */
class VisitRecorder extends Component
{
    use TenantAware;

    public string $branch = '';

    public string $lookup = '';

    public string $receipt = '';

    public string $amount = '';

    #[Locked]
    public ?string $customerPublicId = null;

    /** @var array<string, mixed>|null */
    #[Locked]
    public ?array $found = null;

    /** @var array<string, mixed>|null */
    #[Locked]
    public ?array $result = null;

    #[Locked]
    public string $idempotencyKey = '';

    public function mount(): void
    {
        $this->branch = (string) $this->branches()->first()?->public_id;
    }

    public function find(CustomerService $customers): void
    {
        $this->resetErrorBag();
        $this->found = null;
        $this->result = null;
        $this->customerPublicId = null;
        if (! $this->throttle()) {
            return;
        }

        $customer = $customers->findByVisitCode($this->lookup);
        if ($customer === null && $this->canSearch() && trim($this->lookup) !== '' && preg_match('/[@0-9]/', $this->lookup) === 1) {
            $customer = $customers->search($this->lookup)->where('status', 'active')->first();
        }
        if ($customer === null) {
            $this->addError('lookup', $this->canSearch()
                ? __('No active customer has this visit code, phone or email. Visit codes change every few minutes: ask for the current one.')
                : __('This visit code is not valid. Visit codes change every few minutes: ask for the current one.'));

            return;
        }

        $this->customerPublicId = $customer->public_id;
        $this->found = [
            'name' => $customer->displayName(),
            'since' => $customer->registered_at->format('j M Y'),
        ];
        $this->idempotencyKey = (string) Str::uuid();
        $this->receipt = '';
        $this->amount = '';
    }

    public function record(CustomerVisitService $visits): void
    {
        $this->resetErrorBag();
        $branch = $this->selectedBranch();
        $customer = $this->customerPublicId !== null ? Customer::query()->where('public_id', $this->customerPublicId)->first() : null;
        if ($branch === null) {
            $this->addError('branch', __('Choose the branch.'));

            return;
        }
        if ($customer === null) {
            $this->addError('lookup', __('Find the customer first.'));

            return;
        }

        try {
            $result = $visits->record($customer, $branch, [
                'receipt' => $this->receipt,
                'amount' => $this->amount,
                'idempotency_key' => $this->idempotencyKey,
            ], auth()->user());
        } catch (CustomerRejected $e) {
            $this->addError($e->field ?? 'receipt', $e->getMessage());

            return;
        }

        $this->result = [
            'name' => $customer->displayName(),
            'receipt' => $result->visit->receipt_reference,
            'amount' => Money::format((string) $result->visit->purchase_amount),
            'replayed' => $result->replayed,
            'visits' => $visits->countVisits($customer),
            'loyalty' => $this->earned($result->visit),
        ];
        $this->found = null;
        $this->customerPublicId = null;
        $this->lookup = '';
    }

    public function startOver(): void
    {
        $this->resetErrorBag();
        $this->found = null;
        $this->result = null;
        $this->customerPublicId = null;
        $this->lookup = '';
        $this->receipt = '';
        $this->amount = '';
    }

    public function render(): View
    {
        return view('livewire.tenant.customer.visit-recorder', [
            'branches' => $this->branches(),
            'canSearch' => $this->canSearch(),
        ]);
    }

    /** "Earned 250 points" when the visit earned loyalty (ADR-0020 §4). */
    private function earned(CustomerVisit $visit): ?string
    {
        $earning = app(LoyaltyEarningService::class)->earnedForVisit($visit);

        return $earning->total() > 0 ? __('Earned :units.', ['units' => $earning->unit->format($earning->total())]) : null;
    }

    private function canSearch(): bool
    {
        return app(TenantAccessService::class)->can(auth()->user(), 'customers.view');
    }

    private function throttle(): bool
    {
        $key = 'visit-lookup:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, 30)) {
            $this->addError('lookup', __('Too many attempts. Wait a minute and try again.'));

            return false;
        }
        RateLimiter::hit($key, 60);

        return true;
    }

    /**
     * Branches where the member may record visits.
     *
     * @return Collection<int, Branch>
     */
    private function branches(): Collection
    {
        $access = app(TenantAccessService::class);

        return Branch::query()->where('status', 'active')->orderBy('name')->get()
            ->filter(fn (Branch $b): bool => $access->can(auth()->user(), 'visits.record', branch: $b))->values();
    }

    private function selectedBranch(): ?Branch
    {
        return $this->branch === '' ? null : $this->branches()->firstWhere('public_id', $this->branch);
    }
}
